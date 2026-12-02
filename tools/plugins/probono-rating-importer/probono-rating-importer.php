<?php
/**
 * Plugin Name: ProBono 300 — Rating Importer
 * Description: Предварительная проверка и пакетный импорт участников рейтинга из XLSX.
 * Version: 1.0.1
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) { exit; }

const PBRI_TAX = 'rating_year';
const PBRI_TYPE = 'nominations-list';
const PBRI_TTL = 3600;

function pbri_available() {
	return post_type_exists(PBRI_TYPE) && taxonomy_exists(PBRI_TAX) && extension_loaded('simplexml') && extension_loaded('zlib') && extension_loaded('libxml') && extension_loaded('mbstring') && class_exists('ZipArchive');
}
function pbri_guard() {
	check_ajax_referer('pbri_import', 'nonce');
	if (!current_user_can('manage_options')) { wp_send_json_error('Недостаточно прав.', 403); }
	if (!pbri_available()) { wp_send_json_error('Недоступны тип записи, таксономия или расширения PHP: SimpleXML, zlib, libxml, mbstring, ZipArchive.', 400); }
}
function pbri_norm($value) {
	return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value)), 'UTF-8');
}
function pbri_clean($value) {
	return trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $value)));
}
function pbri_draft_slug($year, $name) {
	return 'pbri-' . hash('sha256', (string) $year . ':' . pbri_norm($name));
}
function pbri_key($id) { return 'pbri_job_' . preg_replace('/[^a-f0-9]/', '', $id); }
function pbri_job($id) {
	$job = get_transient(pbri_key($id));
	if (!$job || (int) $job['user'] !== get_current_user_id()) { wp_send_json_error('Задание не найдено или срок его действия истёк.', 400); }
	return $job;
}
function pbri_save($id, $job) { set_transient(pbri_key($id), $job, PBRI_TTL); }
add_action('pbri_expire_job', function ($id, $year) {
	if (get_transient(pbri_key($id))) { wp_schedule_single_event(time() + PBRI_TTL + 60, 'pbri_expire_job', [$id, $year]); return; }
	$key = 'pbri_year_' . (int) $year;
	if (get_option($key) === $id) { delete_option($key); }
	delete_transient(pbri_key($id));
}, 10, 2);
function pbri_lock($key) {
	$now = time();
	if (add_option($key, $now, '', false)) { return true; }
	global $wpdb;
	$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", $key, $now - 600));
	return add_option($key, $now, '', false);
}
function pbri_year_lock($year, $id) {
	$key = 'pbri_year_' . $year;
	$owner = get_option($key);
	if ($owner && $owner !== $id && !get_transient(pbri_key($owner))) {
		global $wpdb;
		$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, $owner));
		wp_cache_delete($key, 'options');
	}
	add_option($key, $id, '', false);
	return get_option($key) === $id;
}
function pbri_existing($year) {
	$posts = get_posts(['post_type' => PBRI_TYPE, 'post_status' => ['publish', 'pending', 'draft', 'future', 'private'], 'posts_per_page' => -1, 'tax_query' => [['taxonomy' => PBRI_TAX, 'field' => 'term_id', 'terms' => [$year]]]]);
	$map = [];
	foreach ($posts as $post) { $map[pbri_norm($post->post_title)][] = ['id' => $post->ID, 'excerpt' => $post->post_excerpt, 'status' => $post->post_status, 'slug' => $post->post_name]; }
	return $map;
}
function pbri_headers($row) {
	$map = [];
	foreach ($row as $i => $value) {
		$name = pbri_norm($value);
		if ($name === 'номинации') { $name = 'номинация'; }
		if (in_array($name, ['фамилия', 'имя', 'отчество', 'номинация'], true)) {
			if (isset($map[$name])) { return false; }
			$map[$name] = $i;
		}
	}
	return isset($map['фамилия'], $map['имя']) ? $map : false;
}
function pbri_read_sheet($xlsx, $index) {
	$rows = $xlsx->rows($index, 10002);
	if (count($rows) > 10000) { return false; }
	$header = false; $year = ''; $items = [];
	foreach ($rows as $offset => $row) {
		if (!$header) {
			foreach ($row as $cell) { if (preg_match('/\b((?:19|20)\d{2})\s*год/iu', (string) $cell, $m)) { $year = $m[1]; } }
			$header = pbri_headers($row);
			continue;
		}
		$values = array_map('pbri_clean', $row);
		if (!count(array_filter($values, 'strlen'))) { continue; }
		$surname = $values[$header['фамилия']] ?? ''; $first = $values[$header['имя']] ?? '';
		$middle = isset($header['отчество']) ? ($values[$header['отчество']] ?? '') : '';
		$nomination = isset($header['номинация']) ? ($values[$header['номинация']] ?? '') : '';
		$items[] = ['line' => $offset + 1, 'name' => pbri_clean(implode(' ', [$surname, $first, $middle])), 'nomination' => $nomination, 'valid' => $surname !== '' && $first !== ''];
	}
	return $header ? ['year' => $year, 'items' => $items] : false;
}
function pbri_archive_valid($file) {
	$zip = new ZipArchive();
	if (true !== $zip->open($file)) { return false; }
	$total = 0; $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('xl/workbook.xml') !== false;
	for ($i = 0; $i < $zip->numFiles; $i++) {
		$stat = $zip->statIndex($i); $total += $stat['size'];
		if ($total > 30 * MB_IN_BYTES || $zip->numFiles > 1000) { $valid = false; break; }
	}
	$zip->close(); return $valid;
}
add_action('admin_menu', function () {
	add_submenu_page('edit.php?post_type=' . PBRI_TYPE, 'Импорт из Excel', 'Импорт из Excel', 'manage_options', 'pbri-import', 'pbri_page');
});
add_action('admin_notices', function () {
	if (current_user_can('manage_options') && !pbri_available()) {
		echo '<div class="notice notice-error"><p>ProBono 300 — Rating Importer: необходимы CPT nominations-list, таксономия rating_year и расширения PHP SimpleXML, zlib, libxml, mbstring и ZipArchive.</p></div>';
	}
});
function pbri_page() {
	if (!current_user_can('manage_options')) { wp_die('Недостаточно прав.'); }
	if (!pbri_available()) { echo '<div class="notice notice-error"><p>Импорт недоступен: необходимы CPT nominations-list, таксономия rating_year и расширения PHP SimpleXML, zlib, libxml, mbstring и ZipArchive.</p></div>'; return; }
	$years = get_terms(['taxonomy' => PBRI_TAX, 'hide_empty' => false, 'orderby' => 'name', 'order' => 'DESC']);
	wp_enqueue_script('pbri-admin', plugins_url('admin.js', __FILE__), [], (string) filemtime(__DIR__ . '/admin.js'), true);
	wp_localize_script('pbri-admin', 'pbri', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('pbri_import')]);
	?>
	<div class="wrap"><h1>Импорт из Excel</h1>
	<form id="pbri-form"><table class="form-table"><tbody>
	<tr><th><label for="pbri-year">Год рейтинга</label></th><td><select id="pbri-year" name="year" required><option value="">Выберите год</option><?php foreach ($years as $year) : ?><option value="<?php echo esc_attr($year->term_id); ?>"><?php echo esc_html($year->name); ?></option><?php endforeach; ?></select></td></tr>
	<tr><th><label for="pbri-file">Файл XLSX</label></th><td><input type="file" id="pbri-file" name="file" accept=".xlsx" required></td></tr>
	<tr><th><label for="pbri-mode">Режим</label></th><td><select id="pbri-mode" name="mode"><option value="skip">Добавить новых, пропустить существующих</option><option value="update">Добавить новых и обновить существующих</option></select></td></tr>
	</tbody></table><?php submit_button('Предварительный просмотр', 'primary', 'preview'); ?></form>
	<div id="pbri-output" aria-live="polite"></div><progress id="pbri-progress" max="100" value="0" hidden></progress><div id="pbri-count"></div></div>
	<?php
}
add_action('wp_ajax_pbri_upload', function () {
	pbri_guard();
	$year = isset($_POST['year']) ? absint($_POST['year']) : 0; $mode = isset($_POST['mode']) ? sanitize_key($_POST['mode']) : '';
	$term = get_term($year, PBRI_TAX);
	if (!$term || is_wp_error($term) || !in_array($mode, ['skip', 'update'], true)) { wp_send_json_error('Некорректный год или режим.', 400); }
	$file = $_FILES['file'] ?? null;
	if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > 5 * MB_IN_BYTES || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx' || !pbri_archive_valid($file['tmp_name'])) { wp_send_json_error('Нужен корректный XLSX размером до 5 МБ и распакованным размером до 30 МБ.', 400); }
	require_once __DIR__ . '/vendor/SimpleXLSX.php';
	$xlsx = \Shuchkin\SimpleXLSX::parse($file['tmp_name']);
	if (!$xlsx) { wp_send_json_error('Не удалось прочитать XLSX.', 400); }
	$sheets = [];
	foreach ($xlsx->sheetNames() as $index => $name) {
		$data = pbri_read_sheet($xlsx, $index);
		if ($data !== false) { $sheets[] = ['name' => sanitize_text_field($name), 'year' => $data['year'], 'items' => $data['items']]; }
	}
	if (!$sheets) { wp_send_json_error('Не найдены листы с заголовками «Фамилия» и «Имя»; лимит — 10000 строк на лист.', 400); }
	$id = bin2hex(random_bytes(16));
	$job = ['user' => get_current_user_id(), 'year' => $year, 'year_name' => $term->name, 'mode' => $mode, 'filename' => sanitize_file_name($file['name']), 'sheets' => $sheets, 'state' => 'uploaded'];
	pbri_save($id, $job);
	wp_schedule_single_event(time() + PBRI_TTL + 60, 'pbri_expire_job', [$id, $year]);
	wp_send_json_success(['id' => $id, 'sheets' => array_column($sheets, 'name')]);
});
add_action('wp_ajax_pbri_preview', function () {
	pbri_guard(); $id = sanitize_text_field(wp_unslash($_POST['id'] ?? '')); $job = pbri_job($id); $index = isset($_POST['sheet']) ? absint($_POST['sheet']) : 0;
	if ($job['state'] !== 'uploaded' || !isset($job['sheets'][$index])) { wp_send_json_error('Неверный лист или состояние задания.', 400); }
	$sheet = $job['sheets'][$index]; $existing = pbri_existing($job['year']); $groups = []; $issues = []; $valid = 0; $display = [];
	foreach ($sheet['items'] as $item) {
		$display[$item['line']] = $item;
		if (!$item['valid']) { $display[$item['line']]['action'] = 'error'; $display[$item['line']]['reason'] = 'Не указаны фамилия или имя'; $issues[] = ['line' => $item['line'], 'reason' => 'Не указаны фамилия или имя']; continue; }
		$valid++; $groups[pbri_norm($item['name'])][] = $item;
	}
	$actions = []; $duplicates = 0; $matches = 0; $counts = ['create' => 0, 'update' => 0, 'skip' => 0, 'duplicates' => 0, 'errors' => count($issues)];
	foreach ($groups as $key => $rows) {
		$nom = array_unique(array_map(function ($r) { return pbri_norm($r['nomination']); }, array_filter($rows, function ($r) { return $r['nomination'] !== ''; })));
		$db = $existing[$key] ?? []; if ($db) { $matches++; }
		if (count($nom) > 1 || count($db) > 1) { foreach ($rows as $row) { $display[$row['line']]['action'] = 'conflict'; $display[$row['line']]['reason'] = 'Конфликт номинаций или несколько совпадений в базе'; $issues[] = ['line' => $row['line'], 'reason' => 'Конфликт номинаций или несколько совпадений в базе']; $counts['errors']++; } continue; }
		$item = $rows[0];
		foreach ($rows as $row) { if ($row['nomination'] !== '') { $item['nomination'] = $row['nomination']; break; } }
		if (count($rows) > 1) { $duplicates += count($rows) - 1; $counts['duplicates'] += count($rows) - 1; foreach (array_slice($rows, 1) as $row) { $display[$row['line']]['action'] = 'skip'; $display[$row['line']]['reason'] = 'Дубликат в файле'; $issues[] = ['line' => $row['line'], 'reason' => 'Дубликат в файле']; } }
		$recoverable = count($db) === 1 && $db[0]['status'] === 'draft' && $db[0]['slug'] === pbri_draft_slug($job['year'], $item['name']);
		$item['action'] = !$db ? 'create' : (($recoverable || ($job['mode'] === 'update' && $item['nomination'] !== '' && $db[0]['excerpt'] !== $item['nomination'])) ? 'update' : 'skip');
		$display[$item['line']]['action'] = $item['action'];
		$counts[$item['action']]++; $actions[] = $item;
	}
	$job['state'] = 'preview'; $job['sheet'] = $sheet['name']; $job['sheet_year'] = $sheet['year']; $job['items'] = $actions; $job['issues'] = $issues; $job['cursor'] = 0; $job['stats'] = ['create' => 0, 'update' => 0, 'skip' => 0, 'duplicates' => $counts['duplicates'], 'errors' => $counts['errors']]; unset($job['sheets']); pbri_save($id, $job);
	wp_send_json_success(['filename' => $job['filename'], 'sheet' => $job['sheet'], 'year' => $job['year_name'], 'sheet_year' => $sheet['year'], 'total' => count($sheet['items']), 'valid' => $valid, 'invalid' => count($sheet['items']) - $valid, 'duplicates' => $duplicates, 'matches' => $matches, 'counts' => $counts, 'issues' => $issues, 'rows' => array_values($display)]);
});
add_action('wp_ajax_pbri_batch', function () {
	pbri_guard(); $id = sanitize_text_field(wp_unslash($_POST['id'] ?? '')); $key = pbri_key($id) . '_lock';
	if (!pbri_lock($key)) { wp_send_json_error('Этот пакет уже обрабатывается.', 409); }
	register_shutdown_function(function () use ($key) { delete_option($key); });
	try {
		$job = pbri_job($id); $cursor = isset($_POST['cursor']) ? absint($_POST['cursor']) : 0;
		if (!in_array($job['state'], ['preview', 'running'], true) || $cursor !== $job['cursor']) { wp_send_json_error('Состояние задания изменилось. Повторите предварительный просмотр.', 409); }
		$term = get_term($job['year'], PBRI_TAX);
		if (!$term || is_wp_error($term)) { wp_send_json_error('Выбранный год больше не существует.', 400); }
		if ($job['sheet_year'] && $job['sheet_year'] !== $job['year_name'] && empty($_POST['confirm_year'])) { wp_send_json_error('Подтвердите несовпадение годов.', 400); }
		$year_lock = 'pbri_year_' . $job['year'];
		if (!pbri_year_lock($job['year'], $id)) { wp_send_json_error('Для этого года уже выполняется импорт. Дождитесь окончания или истечения срока задания.', 409); }
		$job['state'] = 'running'; pbri_save($id, $job);
		$existing = pbri_existing($job['year']); $end = min($cursor + 50, count($job['items']));
		$slugs = [];
		foreach (array_slice($job['items'], $cursor, $end - $cursor) as $row) { $slugs[] = pbri_draft_slug($job['year'], $row['name']); }
		$drafts = $slugs ? get_posts(['post_type' => PBRI_TYPE, 'post_status' => 'draft', 'posts_per_page' => -1, 'post_name__in' => $slugs]) : [];
		$recoverable_drafts = [];
		foreach ($drafts as $draft) { $recoverable_drafts[$draft->post_name][] = $draft; }
		for ($i = $cursor; $i < $end; $i++) {
			$item = $job['items'][$i]; $matches = $existing[pbri_norm($item['name'])] ?? []; $result = 'skip';
			$slug = pbri_draft_slug($job['year'], $item['name']); $draft_candidates = $recoverable_drafts[$slug] ?? [];
			if (count($matches) > 1 || count($draft_candidates) > 1 || ($draft_candidates && $matches && (int) $draft_candidates[0]->ID !== (int) $matches[0]['id'])) { $result = 'errors'; $job['issues'][] = ['line' => $item['line'], 'reason' => 'Несколько совпадений в базе']; }
			elseif ($draft_candidates) {
				$draft = $draft_candidates[0]; $draft_years = wp_get_object_terms($draft->ID, PBRI_TAX, ['fields' => 'ids']);
				if (pbri_norm($draft->post_title) !== pbri_norm($item['name']) || is_wp_error($draft_years) || count($draft_years) > 1 || ($draft_years && (int) $draft_years[0] !== (int) $job['year'])) {
					$result = 'errors'; $job['issues'][] = ['line' => $item['line'], 'reason' => 'Невозможно безопасно восстановить черновик'];
				} else {
					$assigned = wp_set_object_terms($draft->ID, [$job['year']], PBRI_TAX, false);
					$changes = ['ID' => $draft->ID, 'post_status' => 'publish'];
					if ($job['mode'] === 'update' && $item['nomination'] !== '') { $changes['post_excerpt'] = $item['nomination']; }
					$published = !is_wp_error($assigned) && has_term($job['year'], PBRI_TAX, $draft->ID) ? wp_update_post($changes, true) : false;
					if (!$published || is_wp_error($published)) { $result = 'errors'; $job['issues'][] = ['line' => $item['line'], 'reason' => 'Не удалось восстановить черновик']; }
					else { $result = $matches ? 'update' : 'create'; }
				}
			}
			elseif (!$matches) {
				$post_id = wp_insert_post(['post_type' => PBRI_TYPE, 'post_status' => 'draft', 'post_name' => $slug, 'post_title' => $item['name'], 'post_excerpt' => $item['nomination'] ?: 'Рейтинг'], true);
				if (!is_wp_error($post_id)) {
					$terms = wp_set_object_terms($post_id, [$job['year']], PBRI_TAX, false);
					if (!is_wp_error($terms) && has_term($job['year'], PBRI_TAX, $post_id)) { $published = wp_update_post(['ID' => $post_id, 'post_status' => 'publish'], true); }
				}
				if (is_wp_error($post_id) || !isset($published) || is_wp_error($published)) { $result = 'errors'; $job['issues'][] = ['line' => $item['line'], 'reason' => 'Ошибка создания или назначения года; незавершённая запись оставлена черновиком']; }
				else { $result = 'create'; $existing[pbri_norm($item['name'])][] = ['id' => $post_id, 'excerpt' => $item['nomination'] ?: 'Рейтинг']; }
				unset($published);
			} elseif ($job['mode'] === 'update' && $item['nomination'] !== '' && $matches[0]['excerpt'] !== $item['nomination']) {
				$updated = wp_update_post(['ID' => $matches[0]['id'], 'post_excerpt' => $item['nomination']], true); $result = is_wp_error($updated) ? 'errors' : 'update';
				if (is_wp_error($updated)) { $job['issues'][] = ['line' => $item['line'], 'reason' => 'Не удалось обновить номинацию']; }
			}
			$job['stats'][$result]++; $job['cursor'] = $i + 1; pbri_save($id, $job);
		}
		$done = $job['cursor'] === count($job['items']);
		$response = ['cursor' => $job['cursor'], 'total' => count($job['items']), 'done' => $done, 'stats' => $job['stats'], 'issues' => $job['issues'], 'year' => $job['year_name'], 'list' => admin_url('edit.php?post_type=' . PBRI_TYPE . '&rating_year=' . $job['year'])];
		if ($done) { $job = ['user' => $job['user'], 'state' => 'done', 'response' => $response]; pbri_save($id, $job); delete_option($year_lock); } else { pbri_save($id, $job); }
		wp_send_json_success($response);
	} finally { delete_option($key); }
});
add_action('wp_ajax_pbri_status', function () {
	pbri_guard(); $id = sanitize_text_field(wp_unslash($_POST['id'] ?? '')); $job = pbri_job($id);
	if ($job['state'] === 'done') { wp_send_json_success($job['response']); }
	wp_send_json_success(['cursor' => $job['cursor'], 'total' => count($job['items']), 'done' => false]);
});
