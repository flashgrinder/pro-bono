<?php

const PB_SPECIAL_FLEX = 'field_686fc8b5be620';
const PB_SPECIAL_ROWS = 'field_693c0030a8b1c';
const PB_SPECIAL_EXPERT = 'field_693c0031a8b1c';
const PB_SPECIAL_TERM = 'field_693c0032a8b1c';
const PB_SPECIAL_SNAPSHOT = 'field_693c0033a8b1c';
const PB_REGULAR_ROWS = 'field_693c0040a8b1c';
const PB_REGULAR_EXPERT = 'field_693c0041a8b1c';
const PB_REGULAR_TERM = 'field_693c0042a8b1c';
const PB_REGULAR_SNAPSHOT = 'field_693c0043a8b1c';

add_filter('acf/fields/post_object/result/key=' . PB_SPECIAL_EXPERT, 'pro_bono_expert_year_label', 10, 4);
add_filter('acf/fields/post_object/result/key=' . PB_REGULAR_EXPERT, 'pro_bono_expert_year_label', 10, 4);
// Old values remain in the database, but are no longer edited in the form.
add_filter('acf/prepare_field/key=field_686fc8b5be626', '__return_false');
add_filter('acf/prepare_field/key=field_684eea82d724a', '__return_false');

function pb_winner_configs() {
	return [
		'regular' => ['flex' => 'result-blocks', 'layout' => 'result-block_achievements', 'legacy' => 'achievements_man', 'title' => 'achievements_title', 'name' => 'nomination_winners', 'rows' => PB_REGULAR_ROWS, 'expert' => PB_REGULAR_EXPERT, 'term' => PB_REGULAR_TERM, 'snapshot' => PB_REGULAR_SNAPSHOT],
		'special' => ['flex' => 'result-blocks-special', 'layout' => 'result-block_special', 'legacy' => 'experts_special', 'title' => 'title_special', 'name' => 'special_winners', 'rows' => PB_SPECIAL_ROWS, 'expert' => PB_SPECIAL_EXPERT, 'term' => PB_SPECIAL_TERM, 'snapshot' => PB_SPECIAL_SNAPSHOT],
	];
}

// Keep hidden inputs in the form, but hide both the header and cells, including their width.
add_action('acf/input/admin_head', function () {
	echo '<style>th.acf-th[data-key="' . esc_attr(PB_SPECIAL_SNAPSHOT) . '"],td.acf-field[data-key="' . esc_attr(PB_SPECIAL_SNAPSHOT) . '"],th.acf-th[data-key="' . esc_attr(PB_REGULAR_SNAPSHOT) . '"],td.acf-field[data-key="' . esc_attr(PB_REGULAR_SNAPSHOT) . '"]{display:none!important}</style>';
	$scope = ':is(.acf-field[data-key="' . esc_attr(PB_SPECIAL_ROWS) . '"],.acf-field[data-key="' . esc_attr(PB_REGULAR_ROWS) . '"]) > .acf-input > .acf-repeater > table.acf-table';
	echo '<style>' . $scope . '{table-layout:fixed;width:100%}'
		. $scope . ' > thead > tr > th.acf-row-handle:first-child{width:30px;box-sizing:border-box}'
		. $scope . ' > thead > tr > th.acf-row-handle:last-child{width:36px;box-sizing:border-box}'
		// ACF recalculates table headers on load and refresh and writes an inline width.
		. $scope . ' > thead > tr > th.acf-th:not([data-type="hidden"]){width:calc(50% - 33px)!important;box-sizing:border-box}'
		. $scope . ' > tbody > tr > td.acf-field select,'
		. $scope . ' > tbody > tr > td.acf-field .select2-container{min-width:0;max-width:100%}'
		. '</style>';
});

// Even when a caller bypasses form validation, an unmigrated legacy row must not
// acquire an empty/new marker and thereby hide its old winners.
add_filter('acf/pre_update_value', function ($check, $value, $post_id, $field) {
	if ($check !== null || !empty($GLOBALS['pb_special_migrating'])) { return $check; }
	foreach (pb_winner_configs() as $config) {
		if (($field['key'] ?? '') !== $config['rows'] || !preg_match('/^' . preg_quote($config['flex'], '/') . '_(\d+)_' . preg_quote($config['name'], '/') . '$/', $field['name'] ?? '', $match)) { continue; }
		if (!metadata_exists('post', $post_id, $field['name']) && get_post_meta($post_id, $config['flex'] . '_' . $match[1] . '_' . $config['legacy'], true)) { return true; }
	}
	return $check;
}, 10, 4);

function pb_special_meta_name($index) {
	return pb_winner_meta_name('special', $index);
}
function pb_winner_meta_name($kind, $index) {
	$config = pb_winner_configs()[$kind];
	return $config['flex'] . '_' . (int) $index . '_' . $config['name'];
}

function pb_special_snapshot($term_id, $name) {
	$data = ['term' => (int) $term_id, 'name' => (string) $name];
	return base64_encode(wp_json_encode($data, JSON_UNESCAPED_UNICODE));
}

function pb_special_snapshot_name($value, $term_id) {
	$decoded = base64_decode((string) $value, true);
	$data = $decoded === false ? null : json_decode($decoded, true);
	if (!is_array($data) || !isset($data['term'], $data['name']) || (int) $data['term'] !== (int) $term_id || !is_string($data['name'])) { return ''; }
	return $data['name'];
}

// Capture the term's name when selected; retain the snapshot on later saves and reordering.
add_filter('acf/update_value', function ($value, $post_id, $field) {
	$config = null;
	foreach (pb_winner_configs() as $candidate) { if (($field['key'] ?? '') === $candidate['rows']) { $config = $candidate; break; } }
	if (!$config || !is_array($value)) { return $value; }
	foreach ($value as &$row) {
		if (!is_array($row)) { continue; }
		$id = absint($row[$config['term']] ?? $row['nomination'] ?? 0);
		$snapshot = $row[$config['snapshot']] ?? $row['nomination_snapshot'] ?? '';
		if ($snapshot && pb_special_snapshot_name($snapshot, $id) !== '') {
			$row[$config['snapshot']] = $snapshot;
		} elseif ($id && ($term = get_term($id, 'cats_experts')) && !is_wp_error($term)) {
			$row[$config['snapshot']] = pb_special_snapshot($id, $term->name);
		} else {
			$row[$config['snapshot']] = '';
		}
	}
	unset($row);
	return $value;
}, 5, 3);

function pb_winner_validate($valid, $value, $field) {
	if ($valid !== true || !is_array($value)) { return $valid; }
	$config = null;
	foreach (pb_winner_configs() as $candidate) { if (($field['key'] ?? '') === $candidate['rows']) { $config = $candidate; break; } }
	if (!$config) { return $valid; }
	$seen = [];
	foreach ($value as $key => $row) {
		if ($key === 'acfcloneindex' || !is_array($row)) { continue; }
		$expert = absint($row[$config['expert']] ?? $row['expert'] ?? 0);
		$term = absint($row[$config['term']] ?? $row['nomination'] ?? 0);
		if (!$expert) { continue; }
		$pair = $expert . ':' . $term;
		if (isset($seen[$pair])) { return 'Одинаковая пара «эксперт — номинация» уже указана в этом блоке.'; }
		$seen[$pair] = true;
	}
	return $valid;
}
add_filter('acf/validate_value/key=' . PB_SPECIAL_ROWS, 'pb_winner_validate', 10, 3);
add_filter('acf/validate_value/key=' . PB_REGULAR_ROWS, 'pb_winner_validate', 10, 3);

function pb_special_legacy_pending($post_id) {
	foreach (pb_winner_configs() as $kind => $config) {
		$layouts = get_post_meta($post_id, $config['flex'], true);
		foreach ((array) $layouts as $index => $layout) {
			if ($layout === $config['layout'] && !metadata_exists('post', $post_id, pb_winner_meta_name($kind, $index)) && get_post_meta($post_id, $config['flex'] . '_' . $index . '_' . $config['legacy'], true)) { return true; }
		}
	}
	return false;
}

// Prevent saving an old page through the new form until its legacy winners have been migrated.
add_action('acf/validate_save_post', function () {
	$post_id = isset($_POST['post_ID']) ? absint($_POST['post_ID']) : (isset($_POST['_acf_post_id']) ? absint($_POST['_acf_post_id']) : 0);
	if ($post_id && get_post_type($post_id) === 'page' && pb_special_legacy_pending($post_id)) {
		acf_add_validation_error('', 'Сначала выполните перенос прежних победителей номинаций.');
	}
});

function pb_special_entries($post_id, $index, $legacy, $rows) {
	return pb_winner_entries('special', $post_id, $index, $legacy, $rows);
}

function pb_winner_entries($kind, $post_id, $index, $legacy, $rows) {
	$entries = [];
	if (metadata_exists('post', $post_id, pb_winner_meta_name($kind, $index))) {
		foreach ((array) $rows as $row) {
			if (!is_array($row) || empty($row['expert']) || !$row['expert'] instanceof WP_Post) { continue; }
			$entries[] = ['expert' => $row['expert'], 'label' => pb_special_snapshot_name($row['nomination_snapshot'] ?? '', absint($row['nomination'] ?? 0))];
		}
	} else {
		foreach ((array) $legacy as $expert) {
			if (!$expert instanceof WP_Post) { continue; }
			$terms = $kind === 'special' ? get_the_terms($expert->ID, 'cats_experts') : false;
			$entries[] = ['expert' => $expert, 'label' => (!is_wp_error($terms) && !empty($terms[0])) ? $terms[0]->name : ''];
		}
	}
	return $entries;
}

if (defined('WP_CLI') && WP_CLI) {
	WP_CLI::add_command('pro-bono migrate-special-winners', function ($args, $options) {
		$apply = isset($options['apply']);
		if ($apply && !isset($options['yes'])) { WP_CLI::error('Для переноса укажите --apply --yes.'); }
		$pages = get_posts(['post_type' => 'page', 'post_status' => ['publish', 'private', 'draft', 'pending', 'future'], 'posts_per_page' => -1, 'meta_key' => '_wp_page_template', 'meta_value' => 'page-results.php']);
		$count = ['pages' => 0, 'blocks' => 0, 'winners' => 0, 'already_migrated' => 0, 'conflicts' => 0, 'regular_no_match' => 0, 'regular_ambiguous' => 0];
		$terms = get_terms(['taxonomy' => 'cats_experts', 'hide_empty' => false]);
		if (is_wp_error($terms)) { WP_CLI::error('Не удалось получить категории.'); }
		$term_names = [];
		foreach ($terms as $term) { $term_names[pro_bono_expert_year_normalize($term->name)][] = (int) $term->term_id; }
		foreach ($pages as $page) {
			foreach (pb_winner_configs() as $kind => $config) {
				$layouts = get_post_meta($page->ID, $config['flex'], true);
				foreach ((array) $layouts as $index => $layout) {
					if ($layout !== $config['layout']) { continue; }
					if (metadata_exists('post', $page->ID, pb_winner_meta_name($kind, $index))) { $count['already_migrated']++; continue; }
					$prefix = $config['flex'] . '_' . $index . '_';
					$legacy = get_post_meta($page->ID, $prefix . $config['legacy'], true);
					$ids = is_array($legacy) ? $legacy : ($legacy ? [$legacy] : []);
					$title = (string) get_post_meta($page->ID, $prefix . $config['title'], true);
					$matches = $kind === 'regular' ? ($term_names[pro_bono_expert_year_normalize($title)] ?? []) : [];
					if ($kind === 'regular' && $ids && count($matches) !== 1) {
						$key = $matches ? 'regular_ambiguous' : 'regular_no_match'; $count[$key]++;
						WP_CLI::warning('Категория не определена однозначно: страница ' . $page->ID . ', обычный блок ' . ($index + 1));
					}
					$rows = []; $seen = []; $conflict = false;
					foreach ($ids as $id) {
						$id = absint($id);
						if (!$id || get_post_type($id) !== 'experts') { $conflict = true; break; }
						$expert_terms = $kind === 'special' ? get_the_terms($id, 'cats_experts') : false;
						if (is_wp_error($expert_terms)) { $conflict = true; break; }
						$term = $kind === 'special' ? (!empty($expert_terms[0]) ? (int) $expert_terms[0]->term_id : 0) : (count($matches) === 1 ? $matches[0] : 0);
						$name = $kind === 'special' ? ($term ? $expert_terms[0]->name : '') : $title;
						$pair = $id . ':' . $term;
						if (isset($seen[$pair])) { $conflict = true; break; }
						$seen[$pair] = true;
						$rows[] = [$config['expert'] => $id, $config['term'] => $term, $config['snapshot'] => $name !== '' ? pb_special_snapshot($term, $name) : ''];
					}
					if ($conflict) { $count['conflicts']++; WP_CLI::warning('Неоднозначные данные: страница ' . $page->ID . ', блок ' . ($index + 1)); continue; }
					$count['blocks']++; $count['winners'] += count($rows); $touched[$page->ID] = true;
					if ($apply) {
						$field = acf_get_field($config['rows']);
						if (!$field) { WP_CLI::error('Новое поле ACF недоступно.'); }
						$field['name'] = pb_winner_meta_name($kind, $index);
						$GLOBALS['pb_special_migrating'] = true;
						acf_update_value($rows, $page->ID, $field);
						unset($GLOBALS['pb_special_migrating']);
						acf_flush_value_cache($page->ID, $config['flex']);
						$failed = !metadata_exists('post', $page->ID, $field['name']) || (int) get_post_meta($page->ID, $field['name'], true) !== count($rows);
						foreach ($rows as $row_index => $row) {
							$prefix = $field['name'] . '_' . $row_index . '_';
							if ((int) get_post_meta($page->ID, $prefix . 'expert', true) !== $row[$config['expert']] || (int) get_post_meta($page->ID, $prefix . 'nomination', true) !== $row[$config['term']] || get_post_meta($page->ID, $prefix . 'nomination_snapshot', true) !== $row[$config['snapshot']]) { $failed = true; break; }
						}
						if ($failed) {
							delete_post_meta($page->ID, $field['name']); delete_post_meta($page->ID, '_' . $field['name']);
							WP_CLI::error('Ошибка проверки страницы ' . $page->ID . '; старый список сохранён, повторите перенос.');
						}
					}
				}
			}
		}
		$count['pages'] = count($touched ?? []);
		WP_CLI::log(wp_json_encode(['mode' => $apply ? 'apply' : 'dry-run', 'counts' => $count], JSON_UNESCAPED_UNICODE));
		if ($count['conflicts']) { WP_CLI::warning('Конфликтные блоки не перенесены.'); }
	});
}
