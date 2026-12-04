<?php

function pro_bono_expert_has_quote($quote) {
	$text = html_entity_decode(wp_strip_all_tags((string) $quote), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	return preg_replace('/[\s\p{Z}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $text) !== '';
}
