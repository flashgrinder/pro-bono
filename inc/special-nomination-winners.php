<?php

const PB_SPECIAL_FLEX = 'field_686fc8b5be620';
const PB_SPECIAL_ROWS = 'field_693c0030a8b1c';
const PB_SPECIAL_EXPERT = 'field_693c0031a8b1c';
const PB_SPECIAL_TERM = 'field_693c0032a8b1c';
const PB_SPECIAL_SNAPSHOT = 'field_693c0033a8b1c';

add_filter('acf/fields/post_object/result/key=' . PB_SPECIAL_EXPERT, 'pro_bono_expert_year_label', 10, 4);
// Old values remain in the database, but are no longer edited in the form.
add_filter('acf/prepare_field/key=field_686fc8b5be626', '__return_false');

// Even when a caller bypasses form validation, an unmigrated legacy row must not
// acquire an empty/new marker and thereby hide its old winners.
add_filter('acf/pre_update_value', function ($check, $value, $post_id, $field) {
	if ($check !== null || !empty($GLOBALS['pb_special_migrating']) || ($field['key'] ?? '') !== PB_SPECIAL_ROWS || !preg_match('/^result-blocks-special_(\d+)_special_winners$/', $field['name'] ?? '', $match)) { return $check; }
	if (!metadata_exists('post', $post_id, $field['name']) && get_post_meta($post_id, 'result-blocks-special_' . $match[1] . '_experts_special', true)) { return true; }
	return $check;
}, 10, 4);

function pb_special_meta_name($index) {
	return 'result-blocks-special_' . (int) $index . '_special_winners';
}

function pb_special_snapshot($term_id, $name) {
	$data = ['term' => (int) $term_id, 'name' => (string) $name];
	return base64_encode(wp_json_encode($data, JSON_UNESCAPED_UNICODE));
}

function pb_special_snapshot_name($value, $term_id) {
	$decoded = base64_decode((string) $value, true);
	$data = $decoded === false ? null : json_decode($decoded, true);
	if (!is_array($data) || !isset($data['term'], $data['name']) || (int) $data['term'] !== (int) $term_id || !$term_id || !is_string($data['name'])) { return ''; }
	return $data['name'];
}

// Capture the term's name when selected; retain the snapshot on later saves and reordering.
add_filter('acf/update_value', function ($value, $post_id, $field) {
	if (($field['key'] ?? '') !== PB_SPECIAL_ROWS || !is_array($value)) { return $value; }
	foreach ($value as &$row) {
		if (!is_array($row)) { continue; }
		$id = absint($row[PB_SPECIAL_TERM] ?? $row['nomination'] ?? 0);
		$snapshot = $row[PB_SPECIAL_SNAPSHOT] ?? $row['nomination_snapshot'] ?? '';
		if ($id && pb_special_snapshot_name($snapshot, $id) !== '') {
			$row[PB_SPECIAL_SNAPSHOT] = $snapshot;
		} elseif ($id && ($term = get_term($id, 'cats_experts')) && !is_wp_error($term)) {
			$row[PB_SPECIAL_SNAPSHOT] = pb_special_snapshot($id, $term->name);
		} else {
			$row[PB_SPECIAL_SNAPSHOT] = '';
		}
	}
	unset($row);
	return $value;
}, 5, 3);

add_filter('acf/validate_value/key=' . PB_SPECIAL_ROWS, function ($valid, $value) {
	if ($valid !== true || !is_array($value)) { return $valid; }
	$seen = [];
	foreach ($value as $key => $row) {
		if ($key === 'acfcloneindex' || !is_array($row)) { continue; }
		$expert = absint($row[PB_SPECIAL_EXPERT] ?? $row['expert'] ?? 0);
		$term = absint($row[PB_SPECIAL_TERM] ?? $row['nomination'] ?? 0);
		if (!$expert) { continue; }
		$pair = $expert . ':' . $term;
		if (isset($seen[$pair])) { return 'Одинаковая пара «эксперт — номинация» уже указана в этом блоке.'; }
		$seen[$pair] = true;
	}
	return $valid;
}, 10, 2);

function pb_special_legacy_pending($post_id) {
	$layouts = get_post_meta($post_id, 'result-blocks-special', true);
	foreach ((array) $layouts as $index => $layout) {
		if ($layout === 'result-block_special' && !metadata_exists('post', $post_id, pb_special_meta_name($index)) && get_post_meta($post_id, 'result-blocks-special_' . $index . '_experts_special', true)) { return true; }
	}
	return false;
}

// Prevent saving an old page through the new form until its legacy winners have been migrated.
add_action('acf/validate_save_post', function () {
	$post_id = isset($_POST['post_ID']) ? absint($_POST['post_ID']) : (isset($_POST['_acf_post_id']) ? absint($_POST['_acf_post_id']) : 0);
	if ($post_id && get_post_type($post_id) === 'page' && pb_special_legacy_pending($post_id)) {
		acf_add_validation_error('', 'Сначала выполните перенос прежних победителей специальных номинаций.');
	}
});

function pb_special_entries($post_id, $index, $legacy, $rows) {
	$entries = [];
	if (metadata_exists('post', $post_id, pb_special_meta_name($index))) {
		foreach ((array) $rows as $row) {
			if (!is_array($row) || empty($row['expert']) || !$row['expert'] instanceof WP_Post) { continue; }
			$entries[] = ['expert' => $row['expert'], 'label' => pb_special_snapshot_name($row['nomination_snapshot'] ?? '', absint($row['nomination'] ?? 0))];
		}
	} else {
		foreach ((array) $legacy as $expert) {
			if (!$expert instanceof WP_Post) { continue; }
			$terms = get_the_terms($expert->ID, 'cats_experts');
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
		$count = ['pages' => 0, 'blocks' => 0, 'winners' => 0, 'already_migrated' => 0, 'conflicts' => 0];
		foreach ($pages as $page) {
			$layouts = get_post_meta($page->ID, 'result-blocks-special', true);
			foreach ((array) $layouts as $index => $layout) {
				if ($layout !== 'result-block_special') { continue; }
				if (metadata_exists('post', $page->ID, pb_special_meta_name($index))) { $count['already_migrated']++; continue; }
				$legacy = get_post_meta($page->ID, 'result-blocks-special_' . $index . '_experts_special', true);
				$rows = []; $seen = []; $conflict = false;
				foreach (is_array($legacy) ? $legacy : ($legacy ? [$legacy] : []) as $id) {
					$id = absint($id);
					if (!$id || get_post_type($id) !== 'experts') { $conflict = true; break; }
					$terms = get_the_terms($id, 'cats_experts');
					if (is_wp_error($terms)) { $conflict = true; break; }
					$term = !empty($terms[0]) ? (int) $terms[0]->term_id : 0;
					$pair = $id . ':' . $term;
					if (isset($seen[$pair])) { $conflict = true; break; }
					$seen[$pair] = true;
					$rows[] = [PB_SPECIAL_EXPERT => $id, PB_SPECIAL_TERM => $term, PB_SPECIAL_SNAPSHOT => $term ? pb_special_snapshot($term, $terms[0]->name) : ''];
				}
				if ($conflict) { $count['conflicts']++; WP_CLI::warning('Неоднозначные данные: страница ' . $page->ID . ', блок ' . ($index + 1)); continue; }
				$count['blocks']++; $count['winners'] += count($rows); $touched[$page->ID] = true;
				if ($apply) {
					$field = acf_get_field(PB_SPECIAL_ROWS);
					if (!$field) { WP_CLI::error('Новое поле ACF недоступно.'); }
					$field['name'] = pb_special_meta_name($index);
					$GLOBALS['pb_special_migrating'] = true;
					acf_update_value($rows, $page->ID, $field);
					unset($GLOBALS['pb_special_migrating']);
					acf_flush_value_cache($page->ID, 'result-blocks-special');
					$failed = !metadata_exists('post', $page->ID, $field['name']) || (int) get_post_meta($page->ID, $field['name'], true) !== count($rows);
					foreach ($rows as $row_index => $row) {
						$prefix = $field['name'] . '_' . $row_index . '_';
						if ((int) get_post_meta($page->ID, $prefix . 'expert', true) !== $row[PB_SPECIAL_EXPERT] || (int) get_post_meta($page->ID, $prefix . 'nomination', true) !== $row[PB_SPECIAL_TERM] || get_post_meta($page->ID, $prefix . 'nomination_snapshot', true) !== $row[PB_SPECIAL_SNAPSHOT]) { $failed = true; break; }
					}
					if ($failed) {
						delete_post_meta($page->ID, $field['name']);
						delete_post_meta($page->ID, '_' . $field['name']);
						WP_CLI::error('Ошибка проверки страницы ' . $page->ID . '; старый список сохранён, повторите перенос.');
					}
				}
			}
		}
		$count['pages'] = count($touched ?? []);
		WP_CLI::log(wp_json_encode(['mode' => $apply ? 'apply' : 'dry-run', 'counts' => $count], JSON_UNESCAPED_UNICODE));
		if ($count['conflicts']) { WP_CLI::warning('Конфликтные блоки не перенесены.'); }
	});
}
