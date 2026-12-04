<?php
	define('STANDART_DIR', get_stylesheet_directory_uri() . '/prod/');
	define('ROOT_DIR', get_stylesheet_directory_uri());

	/* Actions */
	include_once(__DIR__ . '/inc/actions.php');
	/* Filters */
	include_once(__DIR__ . '/inc/filters.php');
	/* Post type - Experts */
	include_once(__DIR__ . '/inc/post-type_experts.php');
	/* Post type - Cases */
	include_once(__DIR__ . '/inc/post-type_cases.php');
	/* Post type - Nominations-list */
	include_once(__DIR__ . '/inc/post-type_nominations-list.php');
	/* Rating years for the nominations list */
	include_once(__DIR__ . '/inc/rating-years.php');
	/* Rating years for expert cards */
	include_once(__DIR__ . '/inc/expert-rating-years.php');
	/* Per-rating special nomination winners */
	include_once(__DIR__ . '/inc/special-nomination-winners.php');
	/* Expert card quote availability */
	include_once(__DIR__ . '/inc/expert-card.php');
	/* Taxonomies */
	include_once(__DIR__ . '/inc/taxonomies.php');
