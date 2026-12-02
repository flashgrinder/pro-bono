<?php

	const PRO_BONO_EXPERT_YEARS_FIELD = 'field_693c0021a8b1c';
	const PRO_BONO_EXPERT_YEARS_META = 'expert_rating_years';

	function pro_bono_expert_year_field_available() {
		if (!function_exists('acf_get_field') || !function_exists('update_field')) { return false; }
		$field = acf_get_field(PRO_BONO_EXPERT_YEARS_FIELD);
		return $field && $field['name'] === PRO_BONO_EXPERT_YEARS_META && $field['type'] === 'taxonomy' && $field['taxonomy'] === 'rating_year' && empty($field['save_terms']) && empty($field['load_terms']);
	}

	function pro_bono_expert_year_terms() {
		$terms = get_terms(['taxonomy' => 'rating_year', 'hide_empty' => false]);
		$years = [];
		if (is_wp_error($terms)) { return $years; }
		foreach ($terms as $term) {
			if (preg_match('/^\d{4}$/D', $term->name)) { $years[(int) $term->term_id] = $term->name; }
		}
		return $years;
	}

	function pro_bono_expert_year_ids($value, $terms) {
		$ids = [];
		foreach ((array) $value as $id) {
			if ((is_int($id) || (is_string($id) && ctype_digit($id))) && isset($terms[(int) $id])) { $ids[(int) $id] = (int) $id; }
		}
		return array_values($ids);
	}

	function pro_bono_expert_year_names($ids, $terms) {
		$names = [];
		foreach (pro_bono_expert_year_ids($ids, $terms) as $id) { $names[$terms[$id]] = $terms[$id]; }
		sort($names, SORT_STRING);
		return array_values($names);
	}

	function pro_bono_expert_year_label($title, $post, $field, $post_id) {
		if (!$post instanceof WP_Post || $post->post_type !== 'experts') { return $title; }
		$years = pro_bono_expert_year_names(get_post_meta($post->ID, PRO_BONO_EXPERT_YEARS_META, true), pro_bono_expert_year_terms());
		return $title . ' (' . ($years ? implode(', ', $years) : 'год не указан') . ')';
	}
	add_filter('acf/fields/post_object/result/key=field_684eea82d724a', 'pro_bono_expert_year_label', 10, 4);
	add_filter('acf/fields/post_object/result/key=field_686fc8b5be626', 'pro_bono_expert_year_label', 10, 4);

	function pro_bono_expert_year_normalize($value) {
		return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value)), 'UTF-8');
	}

	/** Read-only snapshot. IDs from page fields are evidence; names are suggestions only. */
	function pro_bono_expert_year_report() {
		$terms = pro_bono_expert_year_terms();
		$statuses = ['publish', 'private', 'draft', 'pending', 'future'];
		$experts = get_posts(['post_type' => 'experts', 'post_status' => $statuses, 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']);
		$people = []; $names = [];
		foreach ($experts as $expert) {
			$key = pro_bono_expert_year_normalize($expert->post_title);
			$raw = get_post_meta($expert->ID, PRO_BONO_EXPERT_YEARS_META, true);
			$people[$expert->ID] = ['id' => $expert->ID, 'title' => $expert->post_title, 'current' => pro_bono_expert_year_ids($raw, $terms), 'has_value' => !empty($raw), 'links' => [], 'names' => [], 'conflict' => false, 'reasons' => []];
			if ($key !== '') { $names[$key][] = $expert->ID; }
		}

		$pages = get_posts(['post_type' => 'page', 'post_status' => $statuses, 'posts_per_page' => -1, 'meta_key' => '_wp_page_template', 'meta_value' => 'page-results.php']);
		foreach ($pages as $page) {
			$year = get_field('rating_year', $page->ID);
			$year = $year instanceof WP_Term ? $year->term_id : $year;
			if (!is_numeric($year) || !isset($terms[(int) $year])) { continue; }
			foreach (['result-blocks' => 'achievements_man', 'result-blocks-special' => 'experts_special'] as $block => $field) {
				$rows = get_field($block, $page->ID);
				if (!is_array($rows)) { continue; }
				foreach ($rows as $index => $row) {
					if (!is_array($row)) { continue; }
					if ($block === 'result-blocks-special') {
						$entries = pb_special_entries($page->ID, $index, $row['experts_special'] ?? [], $row['special_winners'] ?? []);
						$experts = array_column($entries, 'expert');
					} else {
						$experts = (array) ($row[$field] ?? []);
					}
					foreach ($experts as $expert) {
						$id = $expert instanceof WP_Post ? $expert->ID : (is_numeric($expert) ? (int) $expert : 0);
						if (isset($people[$id])) { $people[$id]['links'][(int) $year] = (int) $year; }
					}
				}
			}
		}

		$participants = get_posts(['post_type' => 'nominations-list', 'post_status' => 'publish', 'posts_per_page' => -1]);
		$participant_ids = wp_list_pluck($participants, 'ID');
		$relationships = $participant_ids ? wp_get_object_terms($participant_ids, 'rating_year', ['fields' => 'all_with_object_id']) : [];
		if (is_wp_error($relationships)) { return $relationships; }
		$years_by_post = [];
		foreach ($relationships as $relationship) {
			if (isset($terms[(int) $relationship->term_id])) { $years_by_post[(int) $relationship->object_id][] = (int) $relationship->term_id; }
		}
		$matches = [];
		foreach ($participants as $participant) {
			$key = pro_bono_expert_year_normalize($participant->post_title);
			if ($key === '' || !isset($names[$key])) { continue; }
			$years = array_unique($years_by_post[$participant->ID] ?? []);
			if (count($years) > 1) { foreach ($names[$key] as $id) { $people[$id]['conflict'] = true; $people[$id]['reasons']['participant_years'] = 'У участника несколько годов'; } }
			foreach ($years as $year) { $matches[$key][$year][] = $participant->ID; }
		}
		foreach ($people as &$person) {
			$key = pro_bono_expert_year_normalize($person['title']);
			if ($key !== '' && count($names[$key] ?? []) > 1) { $person['conflict'] = true; $person['reasons']['experts'] = 'Несколько карточек с одинаковым ФИО'; }
			foreach ($matches[$key] ?? [] as $year => $ids) {
				if (count($ids) > 1) { $person['conflict'] = true; $person['reasons']['participants'] = 'Несколько участников с одинаковым ФИО за один год'; }
				if (!isset($person['links'][$year])) { $person['names'][(int) $year] = (int) $year; }
			}
			$person['links'] = array_values($person['links']);
			$person['names'] = array_values($person['names']);
			$person['status'] = $person['has_value'] ? 'assigned' : ($person['conflict'] ? 'conflict' : (($person['links'] || $person['names']) ? 'ready' : 'unmatched'));
		}
		unset($person);
		return ['people' => $people, 'terms' => $terms];
	}

	function pro_bono_expert_year_save($post_id, $years, $only_empty = true) {
		if (!pro_bono_expert_year_field_available() || get_post_type($post_id) !== 'experts' || !current_user_can('edit_post', $post_id)) { return false; }
		$terms = pro_bono_expert_year_terms();
		$years = pro_bono_expert_year_ids($years, $terms);
		if (!$years) { return false; }
		$raw = get_post_meta($post_id, PRO_BONO_EXPERT_YEARS_META, true);
		$reference = get_post_meta($post_id, '_' . PRO_BONO_EXPERT_YEARS_META, true);
		if ($reference !== '' && $reference !== PRO_BONO_EXPERT_YEARS_FIELD) { return false; }
		if ($only_empty && !empty($raw)) { return false; }
		if (!$only_empty) {
			// Preserve even unknown existing values; the manual operation only appends.
			$previous = is_array($raw) ? $raw : (($raw === '' || $raw === null || $raw === false) ? [] : [$raw]);
			$years = array_values(array_unique(array_merge($previous, $years), SORT_STRING));
			if (count($previous) === count($years) && !array_diff(array_map('strval', $years), array_map('strval', $previous))) { return true; }
		}
		update_field(PRO_BONO_EXPERT_YEARS_FIELD, $years, $post_id);
		$saved = get_post_meta($post_id, PRO_BONO_EXPERT_YEARS_META, true);
		return is_array($saved) && !array_diff(array_map('strval', $years), array_map('strval', $saved));
	}

	add_action('admin_menu', function () {
		add_submenu_page('edit.php?post_type=experts', 'Назначение годов рейтинга', 'Назначение годов рейтинга', 'manage_options', 'pro-bono-expert-years', 'pro_bono_expert_year_admin_page');
	});

	function pro_bono_expert_year_admin_page() {
		if (!current_user_can('manage_options')) { wp_die('Недостаточно прав.'); }
		if (!function_exists('get_field') || !pro_bono_expert_year_field_available() || !taxonomy_exists('rating_year') || !extension_loaded('mbstring')) {
			echo '<div class="notice notice-error"><p>Необходимы ACF, таксономия годов рейтинга и расширение PHP mbstring.</p></div>'; return;
		}
		$report = pro_bono_expert_year_report();
		if (is_wp_error($report)) { echo '<div class="notice notice-error"><p>' . esc_html($report->get_error_message()) . '</p></div>'; return; }
		$people = $report['people']; $terms = $report['terms'];
		$counts = ['assigned' => 0, 'conflict' => 0, 'unmatched' => 0, 'ready' => 0, 'links' => 0, 'names' => 0, 'all_conflicts' => 0];
		foreach ($people as $person) {
			$counts[$person['status']]++;
			if ($person['links']) { $counts['links']++; }
			if ($person['names']) { $counts['names']++; }
			if ($person['conflict']) { $counts['all_conflicts']++; }
		}
		wp_enqueue_script('pro-bono-expert-years', get_stylesheet_directory_uri() . '/inc/expert-rating-years.js', [], (string) filemtime(__DIR__ . '/expert-rating-years.js'), true);
		wp_localize_script('pro-bono-expert-years', 'proBonoExpertYears', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('pro_bono_expert_year_apply')]);
		?>
		<div class="wrap"><h1>Назначение годов рейтинга</h1>
		<p>Предварительный просмотр не меняет данные. Уже заполненные карточки и конфликты не обновляются автоматически; годы по ФИО требуют отдельного подтверждения.</p>
		<p><?php echo esc_html(sprintf('Карточек: %d; уже с годами: %d; со связями страниц: %d; с предложениями по ФИО: %d; конфликтов: %d; без совпадений: %d; доступны для обновления: %d; будут пропущены: %d.', count($people), $counts['assigned'], $counts['links'], $counts['names'], $counts['all_conflicts'], $counts['unmatched'], $counts['ready'], count($people) - $counts['ready'])); ?></p>
		<p><label>Поиск по ФИО: <input type="search" id="expert-year-search"></label>
		<label>Статус: <select id="expert-year-status"><option value="all">Все</option><option value="ready">Можно назначить</option><option value="assigned">Уже заполнено</option><option value="conflict">Конфликт</option><option value="unmatched">Не определён</option></select></label>
		<label>Источник: <select id="expert-year-source"><option value="all">Все</option><option value="links">Связи страниц</option><option value="names">Совпадение ФИО</option><option value="none">Нет источника</option></select></label>
		<label>Показывать: <select id="expert-year-size"><option>25</option><option>50</option><option>100</option><option value="all">Все</option></select></label></p>
		<p><button type="button" class="button" id="expert-year-select">Выделить все подходящие</button> <button type="button" class="button" id="expert-year-clear">Снять выделение</button> <span id="expert-year-selection"></span></p>
		<table class="widefat striped" id="expert-year-table"><thead><tr><th>Выбрать</th><th>ФИО эксперта</th><th>Уже назначены</th><th>По связям страниц</th><th>Дополнительно по ФИО</th><th>Статус</th></tr></thead><tbody>
		<?php foreach ($people as $person) :
			$labels = ['ready' => 'Можно назначить', 'assigned' => 'Уже заполнено — только вручную', 'conflict' => 'Конфликт — требуется ручная проверка', 'unmatched' => 'Не определён'];
			$current = pro_bono_expert_year_names($person['current'], $terms);
			$links = pro_bono_expert_year_names($person['links'], $terms);
			$names = pro_bono_expert_year_names($person['names'], $terms);
			?>
			<tr data-status="<?php echo esc_attr($person['status']); ?>" data-conflict="<?php echo $person['conflict'] ? '1' : '0'; ?>" data-links="<?php echo $links ? '1' : '0'; ?>" data-names="<?php echo $names ? '1' : '0'; ?>">
				<td><input type="checkbox" value="<?php echo esc_attr($person['id']); ?>" <?php disabled($person['status'] !== 'ready'); ?> aria-label="<?php echo esc_attr('Выбрать ' . $person['title']); ?>"></td>
				<td class="expert-year-name"><?php echo esc_html($person['title']); ?></td>
				<td><?php echo esc_html($current ? implode(', ', $current) : ($person['has_value'] ? 'Неизвестные значения — проверьте вручную' : '—')); ?></td>
				<td><?php echo esc_html($links ? implode(', ', $links) : '—'); ?></td>
				<td><?php echo esc_html($names ? implode(', ', $names) : '—'); ?></td>
				<td><?php echo esc_html($labels[$person['status']] . ($person['reasons'] ? ': ' . implode('; ', $person['reasons']) : '')); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<p><button type="button" class="button" id="expert-year-prev">← Назад</button> <span id="expert-year-range"></span> <button type="button" class="button" id="expert-year-next">Вперёд →</button></p>
		<p><label><input type="checkbox" id="expert-year-use-links" checked> Подтвердить годы по существующим связям страниц</label><br>
		<label><input type="checkbox" id="expert-year-use-names"> Отдельно подтвердить проверенные предложения по совпадению ФИО</label></p>
		<p><button type="button" class="button button-primary" id="expert-year-apply">Применить к отмеченным карточкам</button></p>
		<p id="expert-year-progress" aria-live="polite"></p></div>
		<?php
	}

	add_action('wp_ajax_pro_bono_expert_year_apply', function () {
		check_ajax_referer('pro_bono_expert_year_apply', 'nonce');
		if (!current_user_can('manage_options') || !pro_bono_expert_year_field_available() || !taxonomy_exists('rating_year') || !extension_loaded('mbstring')) { wp_send_json_error('Недостаточно прав или отсутствуют необходимые компоненты.', 403); }
		$ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_values(array_unique(array_map('absint', $_POST['ids']))) : [];
		$links = !empty($_POST['links']) && $_POST['links'] === '1'; $names = !empty($_POST['names']) && $_POST['names'] === '1';
		if (!$ids || count($ids) > 50 || (!$links && !$names)) { wp_send_json_error('Некорректный пакет.', 400); }
		$report = pro_bono_expert_year_report();
		if (is_wp_error($report)) { wp_send_json_error('Не удалось проверить годы участников. Данные не изменены.', 500); }
		$result = ['updated' => 0, 'skipped' => 0, 'errors' => 0];
		foreach ($ids as $id) {
			$person = $report['people'][$id] ?? null;
			if (!$person || $person['status'] !== 'ready' || !current_user_can('edit_post', $id)) { $result['skipped']++; continue; }
			$years = array_values(array_unique(array_merge($links ? $person['links'] : [], $names ? $person['names'] : [])));
			if (!$years || !empty(get_post_meta($id, PRO_BONO_EXPERT_YEARS_META, true))) { $result['skipped']++; continue; }
			if (pro_bono_expert_year_save($id, $years, true)) { $result['updated']++; } else { $result['errors']++; }
		}
		wp_send_json_success($result);
	});

	add_filter('manage_experts_posts_columns', function ($columns) { $columns['expert_rating_years'] = 'Годы рейтинга'; return $columns; });
	add_action('manage_experts_posts_custom_column', function ($column, $post_id) {
		if ($column !== 'expert_rating_years') { return; }
		$raw = get_post_meta($post_id, PRO_BONO_EXPERT_YEARS_META, true);
		$names = pro_bono_expert_year_names($raw, pro_bono_expert_year_terms());
		echo esc_html($names ? implode(', ', $names) : (!empty($raw) ? 'Неизвестные значения' : '—'));
	}, 10, 2);

	add_action('restrict_manage_posts', function ($post_type, $which) {
		if ($post_type !== 'experts' || $which !== 'top') { return; }
		$selected = isset($_GET['expert_rating_year_filter']) ? sanitize_text_field(wp_unslash($_GET['expert_rating_year_filter'])) : '';
		$terms = pro_bono_expert_year_terms(); asort($terms, SORT_STRING);
		?>
		<label class="screen-reader-text" for="expert-rating-year-filter">Год рейтинга</label>
		<select name="expert_rating_year_filter" id="expert-rating-year-filter"><option value="">Все годы рейтинга</option><option value="none" <?php selected($selected, 'none'); ?>>Без назначенного года</option>
		<?php foreach ($terms as $id => $year) : ?><option value="<?php echo esc_attr($id); ?>" <?php selected($selected, (string) $id); ?>><?php echo esc_html($year); ?></option><?php endforeach; ?></select>
		<?php
	}, 10, 2);

	add_action('pre_get_posts', function ($query) {
		global $pagenow;
		if (!is_admin() || $pagenow !== 'edit.php' || !$query->is_main_query() || $query->get('post_type') !== 'experts' || empty($_GET['expert_rating_year_filter'])) { return; }
		$filter = sanitize_text_field(wp_unslash($_GET['expert_rating_year_filter']));
		if ($filter === 'none') {
			$condition = ['relation' => 'OR', ['key' => PRO_BONO_EXPERT_YEARS_META, 'compare' => 'NOT EXISTS'], ['key' => PRO_BONO_EXPERT_YEARS_META, 'value' => '', 'compare' => '='], ['key' => PRO_BONO_EXPERT_YEARS_META, 'value' => 'a:0:{}', 'compare' => '=']];
		} elseif (ctype_digit($filter) && isset(pro_bono_expert_year_terms()[(int) $filter])) {
			$condition = ['relation' => 'OR', ['key' => PRO_BONO_EXPERT_YEARS_META, 'value' => '"' . (int) $filter . '"', 'compare' => 'LIKE'], ['key' => PRO_BONO_EXPERT_YEARS_META, 'value' => 'i:' . (int) $filter . ';', 'compare' => 'LIKE']];
		} else { return; }
		$existing = $query->get('meta_query');
		$query->set('meta_query', $existing ? ['relation' => 'AND', $existing, $condition] : $condition);
	});

	add_filter('bulk_actions-edit-experts', function ($actions) {
		if (current_user_can('manage_options')) { $actions['pro_bono_add_expert_year'] = 'Добавить выбранный год рейтинга'; }
		return $actions;
	});

	add_filter('handle_bulk_actions-edit-experts', function ($redirect, $action, $post_ids) {
		if ($action !== 'pro_bono_add_expert_year') { return $redirect; }
		if (!current_user_can('manage_options') || !isset($_REQUEST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'bulk-posts')) { wp_die('Недостаточно прав или неверный проверочный код.'); }
		$year = isset($_REQUEST['expert_rating_year_filter']) ? absint($_REQUEST['expert_rating_year_filter']) : 0;
		if (!$year || !isset(pro_bono_expert_year_terms()[$year])) { return add_query_arg('expert_year_bulk_error', 'year', $redirect); }
		$updated = 0; $errors = 0;
		foreach (array_unique(array_map('absint', $post_ids)) as $id) {
			if (pro_bono_expert_year_save($id, [$year], false)) { $updated++; } else { $errors++; }
		}
		return add_query_arg(['expert_year_bulk_updated' => $updated, 'expert_year_bulk_errors' => $errors], $redirect);
	}, 10, 3);

	add_action('admin_notices', function () {
		if (!current_user_can('manage_options') || !isset($_GET['post_type']) || $_GET['post_type'] !== 'experts') { return; }
		if (isset($_GET['expert_year_bulk_error'])) { echo '<div class="notice notice-error is-dismissible"><p>Выберите существующий год в фильтре «Год рейтинга» перед групповым действием.</p></div>'; }
		if (isset($_GET['expert_year_bulk_updated'])) {
			$updated = absint($_GET['expert_year_bulk_updated']); $errors = isset($_GET['expert_year_bulk_errors']) ? absint($_GET['expert_year_bulk_errors']) : 0;
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(sprintf('Обработано карточек: %d; ошибок: %d.', $updated, $errors)) . '</p></div>';
		}
	});
