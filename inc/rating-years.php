<?php

	const PRO_BONO_RATING_YEAR_TAXONOMY = 'rating_year';
	const PRO_BONO_RATING_YEAR_FIELD_KEY = 'field_693c0001a8b1c';
	const PRO_BONO_RATING_YEAR_MIGRATION_OPTION = 'pro_bono_rating_year_2025_migration';

	add_action('init', function () {
		register_taxonomy(PRO_BONO_RATING_YEAR_TAXONOMY, ['nominations-list'], [
			'labels' => [
				'name' => 'Годы рейтинга',
				'singular_name' => 'Год рейтинга',
				'search_items' => 'Найти год',
				'all_items' => 'Все годы рейтинга',
				'edit_item' => 'Редактировать год рейтинга',
				'update_item' => 'Обновить год рейтинга',
				'add_new_item' => 'Добавить год рейтинга',
				'new_item_name' => 'Название года рейтинга',
				'menu_name' => 'Годы рейтинга',
			],
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => true,
			'show_admin_column' => false,
			'show_in_rest' => true,
			'show_tagcloud' => false,
			'show_in_nav_menus' => false,
			'hierarchical' => false,
			'meta_box_cb' => 'pro_bono_rating_year_metabox',
			'rewrite' => false,
			'query_var' => true,
		]);
	});

	/** Only four-digit calendar years can be created through the standard taxonomy screen. */
	add_filter('pre_insert_term', function ($term, $taxonomy) {
		if (PRO_BONO_RATING_YEAR_TAXONOMY !== $taxonomy) {
			return $term;
		}

		$year = trim(wp_strip_all_tags($term));
		if (!preg_match('/^\\d{4}$/', $year)) {
			return new WP_Error('invalid_rating_year', 'Укажите год в формате YYYY, например 2026.');
		}

		return $year;
	}, 10, 2);

	/** A select prevents assigning more than one year in the participant editor. */
	function pro_bono_rating_year_metabox($post) {
		$selected_terms = wp_get_object_terms($post->ID, PRO_BONO_RATING_YEAR_TAXONOMY, ['fields' => 'ids']);
		$selected = is_wp_error($selected_terms) || empty($selected_terms) ? 0 : (int) $selected_terms[0];
		$terms = get_terms([
			'taxonomy' => PRO_BONO_RATING_YEAR_TAXONOMY,
			'hide_empty' => false,
			'orderby' => 'name',
			'order' => 'DESC',
		]);

		wp_nonce_field('pro_bono_rating_year_save', 'pro_bono_rating_year_nonce');
		?>
		<label class="screen-reader-text" for="pro-bono-rating-year">Год рейтинга</label>
		<select name="pro_bono_rating_year" id="pro-bono-rating-year" class="widefat">
			<option value="">— Выберите год рейтинга —</option>
			<?php foreach ($terms as $term) : ?>
				<option value="<?php echo esc_attr($term->term_id); ?>" <?php selected($selected, $term->term_id); ?>><?php echo esc_html($term->name); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description">Для участника можно выбрать только один год рейтинга.</p>
		<?php
	}

	add_action('save_post_nominations-list', function ($post_id) {
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}

		if (!isset($_POST['pro_bono_rating_year_nonce']) || !wp_verify_nonce($_POST['pro_bono_rating_year_nonce'], 'pro_bono_rating_year_save')) {
			return;
		}

		if (!current_user_can('edit_post', $post_id)) {
			return;
		}

		$term_id = isset($_POST['pro_bono_rating_year']) ? absint($_POST['pro_bono_rating_year']) : 0;
		if (!$term_id) {
			wp_set_object_terms($post_id, [], PRO_BONO_RATING_YEAR_TAXONOMY, false);
			return;
		}

		$term = get_term($term_id, PRO_BONO_RATING_YEAR_TAXONOMY);
		if (!$term || is_wp_error($term)) {
			return;
		}

		wp_set_object_terms($post_id, [$term_id], PRO_BONO_RATING_YEAR_TAXONOMY, false);
	});

	add_filter('manage_nominations-list_posts_columns', function ($columns) {
		$columns['rating_year'] = 'Год рейтинга';
		return $columns;
	});

	add_action('manage_nominations-list_posts_custom_column', function ($column, $post_id) {
		if ('rating_year' !== $column) {
			return;
		}

		$terms = get_the_terms($post_id, PRO_BONO_RATING_YEAR_TAXONOMY);
		if (!$terms || is_wp_error($terms)) {
			echo '—';
			return;
		}

		echo esc_html($terms[0]->name);
	}, 10, 2);

	add_action('restrict_manage_posts', function ($post_type) {
		if ('nominations-list' !== $post_type) {
			return;
		}

		$selected = isset($_GET[PRO_BONO_RATING_YEAR_TAXONOMY]) ? absint($_GET[PRO_BONO_RATING_YEAR_TAXONOMY]) : 0;
		wp_dropdown_categories([
			'taxonomy' => PRO_BONO_RATING_YEAR_TAXONOMY,
			'name' => PRO_BONO_RATING_YEAR_TAXONOMY,
			'show_option_all' => 'Все годы рейтинга',
			'hide_empty' => false,
			'orderby' => 'name',
			'order' => 'DESC',
			'selected' => $selected,
			'value_field' => 'term_id',
		]);
	});

	add_filter('parse_query', function ($query) {
		global $pagenow;
		if (!is_admin() || 'edit.php' !== $pagenow || 'nominations-list' !== $query->get('post_type')) {
			return;
		}

		$term_id = isset($_GET[PRO_BONO_RATING_YEAR_TAXONOMY]) ? absint($_GET[PRO_BONO_RATING_YEAR_TAXONOMY]) : 0;
		if (!$term_id) {
			return;
		}

		$term = get_term($term_id, PRO_BONO_RATING_YEAR_TAXONOMY);
		if ($term && !is_wp_error($term)) {
			$query->set(PRO_BONO_RATING_YEAR_TAXONOMY, $term->slug);
		}
	});

	add_action('admin_menu', function () {
		if (get_option(PRO_BONO_RATING_YEAR_MIGRATION_OPTION)) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=nominations-list',
			'Миграция рейтинга 2025',
			'Миграция рейтинга 2025',
			'manage_options',
			'pro-bono-rating-year-migration',
			'pro_bono_render_rating_year_migration_page'
		);
	});

	function pro_bono_get_rating_year_migration_report() {
		$year = get_term_by('name', '2025', PRO_BONO_RATING_YEAR_TAXONOMY);
		$posts = get_posts([
			'post_type' => 'nominations-list',
			'post_status' => 'any',
			'posts_per_page' => -1,
			'fields' => 'ids',
			'orderby' => 'ID',
			'order' => 'ASC',
		]);
		$without_year = [];
		$distribution = [];

		foreach ($posts as $post_id) {
			$terms = wp_get_object_terms($post_id, PRO_BONO_RATING_YEAR_TAXONOMY);
			if (is_wp_error($terms) || empty($terms)) {
				$without_year[] = $post_id;
				continue;
			}
			foreach ($terms as $term) {
				$distribution[$term->name] = isset($distribution[$term->name]) ? $distribution[$term->name] + 1 : 1;
			}
		}

		$page = get_page_by_path('rezultaty-rejtinga-2025', OBJECT, 'page');
		return [
			'year' => $year && !is_wp_error($year) ? $year : null,
			'posts' => $posts,
			'without_year' => $without_year,
			'distribution' => $distribution,
			'page' => $page,
		];
	}

	function pro_bono_run_rating_year_migration() {
		$report = pro_bono_get_rating_year_migration_report();
		$year = $report['year'];
		if (!$year) {
			$created = wp_insert_term('2025', PRO_BONO_RATING_YEAR_TAXONOMY, ['slug' => '2025']);
			if (is_wp_error($created)) {
				return $created;
			}
			$year = get_term($created['term_id'], PRO_BONO_RATING_YEAR_TAXONOMY);
		}

		if (!$report['page']) {
			return new WP_Error('rating_page_missing', 'Страница /rezultaty-rejtinga-2025/ не найдена. Участники не изменены.');
		}

		$assigned = 0;
		foreach ($report['without_year'] as $post_id) {
			$result = wp_set_object_terms($post_id, [$year->term_id], PRO_BONO_RATING_YEAR_TAXONOMY, false);
			if (is_wp_error($result)) {
				return $result;
			}
			$assigned++;
		}

		$current_page_year = (int) get_post_meta($report['page']->ID, 'rating_year', true);
		if ($current_page_year === (int) $year->term_id) {
			$updated = true;
		} elseif (function_exists('update_field')) {
			$updated = update_field(PRO_BONO_RATING_YEAR_FIELD_KEY, $year->term_id, $report['page']->ID);
		} else {
			$updated = update_post_meta($report['page']->ID, 'rating_year', $year->term_id);
			update_post_meta($report['page']->ID, '_rating_year', PRO_BONO_RATING_YEAR_FIELD_KEY);
		}

		if (false === $updated) {
			return new WP_Error('rating_page_not_updated', 'Не удалось назначить год странице рейтинга. Повторите операцию после проверки ACF.');
		}

		update_option(PRO_BONO_RATING_YEAR_MIGRATION_OPTION, [
			'completed_at' => current_time('mysql'),
			'assigned' => $assigned,
			'page_id' => $report['page']->ID,
		]);

		return ['assigned' => $assigned, 'page' => $report['page']];
	}

	function pro_bono_render_rating_year_migration_page() {
		if (!current_user_can('manage_options')) {
			wp_die('Недостаточно прав для выполнения миграции.');
		}

		$notice = null;
		$dry_run_completed = false;
		if ('POST' === $_SERVER['REQUEST_METHOD'] && isset($_POST['pro_bono_rating_year_migration_nonce'])) {
			check_admin_referer('pro_bono_rating_year_migration', 'pro_bono_rating_year_migration_nonce');
			if ('run' === ($_POST['pro_bono_migration_action'] ?? '') && empty(get_option(PRO_BONO_RATING_YEAR_MIGRATION_OPTION))) {
				$notice = pro_bono_run_rating_year_migration();
			} elseif ('dry-run' === ($_POST['pro_bono_migration_action'] ?? '')) {
				$dry_run_completed = true;
			}
		}

		$report = pro_bono_get_rating_year_migration_report();
		$completed = get_option(PRO_BONO_RATING_YEAR_MIGRATION_OPTION);
		?>
		<div class="wrap">
			<h1>Миграция участников рейтинга за 2025 год</h1>
			<?php if ($notice instanceof WP_Error) : ?>
				<div class="notice notice-error"><p><?php echo esc_html($notice->get_error_message()); ?></p></div>
			<?php elseif (is_array($notice)) : ?>
				<div class="notice notice-success"><p><?php echo esc_html(sprintf('Миграция завершена. Год 2025 назначен %d участникам.', $notice['assigned'])); ?></p></div>
			<?php endif; ?>
			<?php if ($dry_run_completed) : ?>
				<div class="notice notice-info"><p>Dry-run выполнен: база данных не изменялась.</p></div>
			<?php endif; ?>
			<?php if ($completed) : ?>
				<div class="notice notice-info"><p><?php echo esc_html(sprintf('Миграция уже завершена %s. Повторный запуск заблокирован.', $completed['completed_at'])); ?></p></div>
			<?php endif; ?>
			<p>Проверка не меняет базу данных. Запуск создаёт термин «2025» при необходимости, назначает его только участникам без года и обновляет только страницу <code>/rezultaty-rejtinga-2025/</code>.</p>
			<table class="widefat striped" style="max-width: 800px">
				<tbody>
					<tr><th>Найдено участников</th><td><?php echo esc_html(count($report['posts'])); ?></td></tr>
					<tr><th>Без назначенного года</th><td><?php echo esc_html(count($report['without_year'])); ?></td></tr>
					<tr><th>Термин 2025</th><td><?php echo $report['year'] ? 'найден' : 'будет создан при запуске'; ?></td></tr>
					<tr><th>Страница для обновления</th><td><?php echo $report['page'] ? esc_html(get_edit_post_link($report['page']->ID, 'display')) : 'не найдена'; ?></td></tr>
					<tr><th>Распределение по годам</th><td><?php echo $report['distribution'] ? esc_html(implode(', ', array_map(function ($year, $count) { return $year . ': ' . $count; }, array_keys($report['distribution']), $report['distribution']))) : 'пока нет назначенных годов'; ?></td></tr>
				</tbody>
			</table>
			<form method="post" style="margin-top: 20px">
				<?php wp_nonce_field('pro_bono_rating_year_migration', 'pro_bono_rating_year_migration_nonce'); ?>
				<input type="hidden" name="pro_bono_migration_action" value="dry-run">
				<?php submit_button('Выполнить dry-run', 'secondary', 'submit', false); ?>
			</form>
			<?php if (!$completed && $report['page']) : ?>
				<form method="post" style="margin-top: 10px" onsubmit="return confirm('Запустить миграцию 2025? Изменения будут внесены в локальную базу данных.');">
					<?php wp_nonce_field('pro_bono_rating_year_migration', 'pro_bono_rating_year_migration_nonce'); ?>
					<input type="hidden" name="pro_bono_migration_action" value="run">
					<?php submit_button('Запустить миграцию 2025', 'primary', 'submit', false); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
