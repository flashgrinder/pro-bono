<?php /* Template Name: Результаты рейтинга */?>
<?php get_header(); ?>

<?php the_post(); ?>
<?php if( have_rows('result-slider') ): ?>
<section class="page-head page-head--slider page-head--slider-result">
	<div class="page-head__body container-full">
		<div class="page-head__splide splide js-page-head-slider-result">
			<div class="page-head__splide-track splide__track">
				<div class="page-head__splide-list splide__list">
					<?php while( have_rows('result-slider') ): the_row();

						$result_slider_img = get_sub_field('result-slider_img');
						$result_slider_img_mobile = get_sub_field('result-slider_img-mobile');
						$result_slider_title = get_sub_field('result-slider_title');
						$result_slider_address = get_sub_field('result-slider_address');
						$result_slider_date = get_sub_field('result-slider_date');

						?>
						<div class="page-head__splide-slide splide__slide">
							<div class="page-head__pic">
								<?php if (!empty($result_slider_img_mobile)) : ?>
									<source media="(max-width: 768px)" srcset="<?php echo esc_url($result_slider_img_mobile['url']); ?>">
								<?php endif; ?>
								<img src="<?php echo esc_url($result_slider_img['url']); ?>" alt="<?php echo esc_attr($result_slider_img['alt']); ?>">
							</div>
							<div class="page-head__inner-slide container d-flex flex-justify-sb">
								<div class="page-head__info">
									<?php if(!empty($result_slider_title)) : ?>
										<div class="page-head__info-title title title--huge title--white title--w-bold">
											<?= $result_slider_title; ?>
										</div>
									<?php endif; ?>
									<?php if(!empty($result_slider_address) || !empty($result_slider_date)) : ?>
										<div class="page-head__info-description">
											<div class="page-head__props">
												<?php if(!empty($result_slider_address)) : ?>
													<div class="page-head__prop">
														<div class="page-head__prop-name text text--small text--white text--w-regular">
															Адрес площадки
														</div>
														<div class="page-head__prop-value text text--pre-large text--white text--w-regular">
															<?= $result_slider_address; ?>
														</div>
													</div>
												<?php endif; ?>
												<?php if(!empty($result_slider_date)) : ?>
													<div class="page-head__prop">
														<div class="page-head__prop-name text text--small text--white text--w-regular">
															Дата
														</div>
														<div class="page-head__prop-value text text--pre-large text--white text--w-regular">
															<?= $result_slider_date; ?>
														</div>
													</div>
												<?php endif; ?>
											</div>
										</div>
									<?php endif; ?>
								</div>
							</div>
						</div>
					<?php endwhile; ?>
				</div>
			</div>
			<div class="slider-nav splide__arrows">
				<button class="slider-nav__splide-arrow slider-nav__splide-arrow--prev splide__arrow splide__arrow--prev">
					<svg class="slider-nav__arrow-icon" width="24px" height="24px">
						<use href="<?= STANDART_DIR; ?>img/svgsprite/sprite.symbol.svg#arrow-left"></use>
					</svg>
				</button>
				<button class="slider-nav__splide-arrow slider-nav__splide-arrow--next splide__arrow splide__arrow--next">
					<svg class="slider-nav__arrow-icon" width="24px" height="24px">
						<use href="<?= STANDART_DIR; ?>img/svgsprite/sprite.symbol.svg#arrow-right"></use>
					</svg>
				</button>
			</div>
		</div>
	</div>
</section>
<?php endif; ?>

<section class="experts experts--results">
	<div class="experts__body container">
		<h3 class="experts__heading title title--big title--primary title--w-bold title--indent text-center">
			<?php the_field('forever_title'); ?>
		</h3>
		<?php $forever_subtitle = get_field('forever_subtitle'); ?>
		<?php if(!empty($forever_subtitle)) : ?>
			<p class="experts__subtitle text text--medium text--primary text--w-regular text-center">
				<?= $forever_subtitle ?>
			</p>
		<?php endif; ?>
		<?php if( have_rows('result-blocks')): ?>
			<?php $regular_page_id = get_the_ID(); ?>
			<div class="experts__nomination-grid">
			<?php while( have_rows('result-blocks')) : the_row(); ?>

				<?php if( get_row_layout() == 'result-block_achievements' ): ?>
					<?php $regular_entries = pb_winner_entries('regular', $regular_page_id, get_row_index() - 1, get_sub_field('achievements_man'), get_sub_field('nomination_winners')); ?>
					<div class="experts__achievements" data-columns="<?php echo esc_attr(min(4, max(1, count($regular_entries)))); ?>">
						<h4 class="experts__result-name text text--medium text--primary text--w-medium">
							<?= get_sub_field('achievements_title'); ?>
						</h4>
						<div class="experts__items">
							<?php if( $regular_entries ):
								foreach( $regular_entries as $regular_entry): $post = $regular_entry['expert']; ?>
									<?php setup_postdata($post); ?>
									<?php $expert_quote = get_field('expert_quote'); $has_quote = pro_bono_expert_has_quote($expert_quote); ?>
									<div class="experts__item white-bg <?php echo $has_quote ? 'js-expert-item' : 'experts__item--static'; ?>">
										<div class="experts__item-pic">
											<?php
												$default_attr = [
													'alt'   => get_the_title()
												];

												$expert_photo = get_the_post_thumbnail( $post->ID, 'full', $default_attr );
												echo $expert_photo ?: '<img src="' . esc_url( get_stylesheet_directory_uri() . '/assets/expert-placeholder.svg' ) . '" alt="">';
											?>
											<?php if ($has_quote) : ?><div class="experts__item-tooltip text text--tiny text--primary text--w-medium text-center">
												Нажмите на карточку, чтобы посмотреть цитату эксперта
											</div><?php endif; ?>
										</div>
										<div class="experts__item-info">
											<div class="experts__item-name text text--primary text--w-bold">
												<?php the_title(); ?>
											</div>
											<div class="experts__item-position text text--small text--primary text--w-regular">
												<?php the_field('expert_position'); ?>
											</div>
											<?php $expert_case = get_field('expert_case'); ?>
											<?php if (!empty($expert_case)) : ?>
												<a href="<?= $expert_case; ?>" class="experts__item-button button button--text">
													<span>Смотреть кейс</span>
													<span class="button__icon-wrap">
							                            <svg width="14" height="14" class="button__icon">
							                                <use href="<?= STANDART_DIR; ?>img/svgsprite/sprite.symbol.svg#arrow-top-right"></use>
							                            </svg>
							                        </span>
												</a>
											<?php endif;?>
										</div>
										<?php if ($has_quote) : ?><div class="experts__item-phrase text text--pre-medium text--primary text--w-medium text-center" tabindex="0">
											“<?php the_field('expert_quote'); ?>”
										</div><?php endif; ?>
									</div>
								<?php endforeach; ?>
								<?php wp_reset_postdata(); ?>
							<?php endif;?>
						</div>
					</div>
				<?php endif; ?>

			<?php endwhile; ?>
			</div>
		<?php endif; ?>
	</div>
</section>


<?php if( have_rows('result-blocks-special')): ?>
<?php $special_page_id = get_the_ID(); ?>
<section class="experts experts--winners b-padding-70">
	<div class="experts__body container">
		<h3 class="experts__heading title title--big title--primary title--w-bold title--indent text-center">
			<?php $special_nominations_title = trim((string) get_field('special_nominations_title')); ?>
			<?php echo esc_html($special_nominations_title !== '' ? $special_nominations_title : 'Победители специальных номинаций'); ?>
		</h3>
		<div class="experts__nomination-grid">
		<?php while( have_rows('result-blocks-special')) : the_row(); ?>

			<?php if( get_row_layout() == 'result-block_special' ): ?>
					<?php $special_entries = pb_special_entries($special_page_id, get_row_index() - 1, get_sub_field('experts_special'), get_sub_field('special_winners')); ?>
					<div class="experts__achievements" data-columns="<?php echo esc_attr(min(4, max(1, count($special_entries)))); ?>" style="margin-top: 60px" style="display:none;">
						<h4 class="experts__result-name text text--medium text--primary text--w-medium">
							<?= get_sub_field('title_special'); ?>
						</h4>
							<div class="experts__items" style="margin-top: 0">
								<?php foreach( $special_entries as $special_entry): $post = $special_entry['expert']; ?>
									<?php setup_postdata($post); ?>
									<?php $expert_quote = get_field('expert_quote'); $has_quote = pro_bono_expert_has_quote($expert_quote); ?>
									<div class="experts__item white-bg <?php echo $has_quote ? 'js-expert-item' : 'experts__item--static'; ?>">
										<div class="experts__item-pic">
											<?php
												$default_attr = [
													'alt'   => get_the_title()
												];

												$expert_photo = get_the_post_thumbnail( $post->ID, 'full', $default_attr );
												echo $expert_photo ?: '<img src="' . esc_url( get_stylesheet_directory_uri() . '/assets/expert-placeholder.svg' ) . '" alt="">';
											?>
											<?php if ($has_quote) : ?><div class="experts__item-tooltip text text--tiny text--primary text--w-medium text-center">
												Нажмите на карточку, чтобы посмотреть цитату эксперта
											</div><?php endif; ?>
											<?php
												if( $special_entry['label'] !== '' ) {
													echo '<div class="experts__item-tag tag text text--tiny text--primary text--w-medium text-center">' . esc_html($special_entry['label']) . '</div>';
												}
											?>
										</div>
										<div class="experts__item-info">
											<div class="experts__item-name text text--primary text--w-bold">
												<?php the_title(); ?>
											</div>
											<div class="experts__item-position text text--small text--primary text--w-regular">
												<?php the_field('expert_position'); ?>
											</div>
											<?php $expert_case = get_field('expert_case'); ?>
											<?php if (!empty($expert_case)) : ?>
												<a href="<?= $expert_case; ?>" class="experts__item-button button button--text">
													<span>Смотреть кейс</span>
													<span class="button__icon-wrap">
							                            <svg width="14" height="14" class="button__icon">
							                                <use href="<?= STANDART_DIR; ?>img/svgsprite/sprite.symbol.svg#arrow-top-right"></use>
							                            </svg>
							                        </span>
												</a>
											<?php endif;?>
										</div>
										<?php if ($has_quote) : ?><div class="experts__item-phrase text text--pre-medium text--primary text--w-medium text-center" tabindex="0">
											“<?php the_field('expert_quote'); ?>”
										</div><?php endif; ?>
									</div>
								<?php endforeach; ?>
								<?php wp_reset_postdata(); ?>
							</div>
					</div>
			<?php endif; ?>

		<?php endwhile; ?>
		</div>
	</div>
</section>
<?php endif;?>


<?php
	global $post;
	$rating_year = get_field('rating_year');
	$rating_year_id = is_object($rating_year) ? $rating_year->term_id : (int) $rating_year;
	$rating_year_term = $rating_year_id ? get_term($rating_year_id, 'rating_year') : null;
	$post_list = new WP_Query(array(
		'post_type'        => 'nominations-list',
		'posts_per_page'   => -1,
		'post_status'      => 'publish',
		'paged'            => get_query_var('paged'),
		'orderby'          => 'title', // ← сортировка по заголовку
		'order'            => 'ASC',   // ← по возрастанию (А → Я)
		'tax_query'        => $rating_year_term && !is_wp_error($rating_year_term) ? [[
			'taxonomy' => 'rating_year',
			'field'    => 'term_id',
			'terms'    => [$rating_year_term->term_id],
		]] : [[
			'taxonomy' => 'rating_year',
			'field'    => 'term_id',
			'terms'    => [0],
		]],
		'suppress_filters' => true
	));

?>
<?php if( $post_list->have_posts() ) : ?>
	<section class="nominations nominations--table b-padding-70">
		<div class="nominations__body container">
			<h3 class="nominations__heading title title--big title--primary title--w-bold title--indent text-center">
				<?php the_field('nominations-table_title'); ?>
			</h3>
			<?php $nominations_table_subtitle = get_field('nominations-table_subtitle'); ?>
			<?php if(!empty($nominations_table_subtitle)) : ?>
				<p class="nominations__subtitle text text--medium text--primary text--w-regular text-center">
					<?= $nominations_table_subtitle; ?>
				</p>
			<?php endif; ?>
			<div class="nominations__table-wrap">
				<input class="nominations__table-search" type="text" id="searchSurname" placeholder="Поиск по фамилии..." />
				<div class="nominations__table" id="nominationsTable">
					<?php while( $post_list->have_posts() ) : $post_list->the_post(); ?>
						<?php $nomination = trim(get_the_excerpt()); ?>
						<div class="nominations__table-item">
							<div class="nominations__table-item-result text text--medium text--primary text--w-medium">
								<?php echo esc_html($nomination ?: 'Рейтинг'); ?>
							</div>
							<div class="nominations__table-item-name text text--medium text--primary text--w-medium">
								<?php the_title(); ?>
							</div>
						</div>
					<?php endwhile; ?>
					<?php wp_reset_postdata(); ?>
				</div>
				<div id="noResultsMessage" class="nominations__table-no-result text text--medium text--primary text--w-medium">Ничего не найдено</div>
			</div>
			<?php $file = get_field('nominations-table_doc'); ?>
			<?php if( $file ): ?>
				<div class="nominations__doc white-bg d-flex flex-align-center flex-justify-sb">
					<div class="nominations__doc-inner d-flex flex-align-center">
						<div class="nominations__doc-icon d-flex flex-align-center flex-justify-center">
							<svg width="24" height="24">
								<use href="<?= STANDART_DIR; ?>img/svgsprite/sprite.symbol.svg#docx"></use>
							</svg>
						</div>
						<div class="nominations__doc-name text text--medium text--primary text--w-regular">
							<?= $file['title']; ?>
						</div>
					</div>
					<a href="<?= $file['url']; ?>" class="nominations__button button button--primary" download>
						<span>Скачать документ</span>
						<span class="button__icon-wrap">
							<svg width="14" height="14" class="button__icon">
								<use href="<?= STANDART_DIR; ?>img/svgsprite/sprite.symbol.svg#arrow-top-right"></use>
							</svg>
						</span>
					</a>
				</div>
			<?php endif; ?>
		</div>
	</section>
<?php  endif; ?>

<?php $experts_cases = get_field('experts_cases'); ?>
<?php if( $experts_cases ): ?>
<section class="experts experts--cases b-padding-70">
	<div class="experts__body container">
		<h3 class="experts__heading title title--big title--primary title--w-bold title--indent text-center">
			Кейсы, которые отметили эксперты
		</h3>
		<div class="experts__items">
		<?php foreach( $experts_cases as $post): ?>
			<?php setup_postdata($post); ?>
			<?php get_template_part('template-parts/template', 'case'); ?>
		<?php endforeach; ?>
			<?php wp_reset_postdata(); ?>
		</div>
	</div>
</section>
<?php endif;?>

<?php get_footer(); ?>
