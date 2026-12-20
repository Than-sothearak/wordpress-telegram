<?php

namespace Blocksy\I18n;

class FallbackProvider extends Provider {
	public function get_id() {
		return 'none';
	}

	public function is_active() {
		return true;
	}

	public function get_current_language( $format = 'locale' ) {
		return self::NOT_KNOWN;
	}

	public function get_languages() {
		return array();
	}

	public function get_switcher_descriptors( $args ) {
		return array();
	}
}
