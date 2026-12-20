<?php

namespace Blocksy\I18n;

class Providers {
	private $registered = array();

	private $active = null;

	public function register( Provider $provider ) {
		$this->registered[] = $provider;
	}

	public function get_active() {
		if ( $this->active ) {
			return $this->active;
		}

		$this->registered = array();

		/**
		 * Fires when Blocksy collects the multilingual providers, before it
		 * picks the active one. Registered providers win over the built-in
		 * ones (Polylang, WPML, TranslatePress, Weglot).
		 *
		 * Plugins load before the theme, so define the provider class inside
		 * the callback:
		 *
		 *     add_action( 'blocksy:i18n:register-providers', function ( $registry ) {
		 *         require_once __DIR__ . '/class-blocksy-provider.php'; // class X extends \Blocksy\I18n\Provider
		 *         $registry->register( new X() );
		 *     } );
		 *
		 * @since 2.1.64
		 *
		 * @param Providers $registry The providers registry.
		 */
		do_action( 'blocksy:i18n:register-providers', $this );

		$candidates = array_merge(
			$this->registered,
			array(
				new PolylangProvider(),
				new WpmlProvider(),
				new TranslatePressProvider(),
				new WeglotProvider(),
			)
		);

		$active = new FallbackProvider();

		foreach ( $candidates as $candidate ) {
			if ( $candidate->is_active() ) {
				$active = $candidate;
				break;
			}
		}

		/**
		 * Filters the active multilingual provider.
		 *
		 * @since 2.1.64
		 *
		 * @param Provider   $provider   The first candidate whose is_active() is true,
		 *                               or the fallback provider.
		 * @param Provider[] $candidates Registered providers, then the built-in ones.
		 */
		$active = apply_filters( 'blocksy:i18n:active-provider', $active, $candidates );

		if ( ! $active instanceof Provider ) {
			$active = new FallbackProvider();
		}

		if ( did_action( 'init' ) ) {
			$this->active = $active;
		}

		return $active;
	}
}
