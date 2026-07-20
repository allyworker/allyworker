<?php
/**
 * Theme ability aggregator.
 *
 * Registers the allyworker-astra (and future theme) ability categories and
 * returns the full list of theme ability instances for inclusion in the
 * main Abilities::create_abilities() array.
 *
 * @package AllyWorker
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace AllyWorker\Abilities\Themes;

use AllyWorker\Abilities\AbstractAbility;
use AllyWorker\Abilities\Themes\Astra\FlushCache;
use AllyWorker\Abilities\Themes\Astra\GetPageSettings;
use AllyWorker\Abilities\Themes\Astra\GetSettings;
use AllyWorker\Abilities\Themes\Astra\SetPageSettings;
use AllyWorker\Abilities\Themes\Astra\UpdateSettings;

/**
 * Class Themes
 *
 * Registers theme-specific ability categories via wp_abilities_api_init
 * (priority 5, before the main Abilities class registers its abilities at 20).
 *
 * @since 1.0.0
 */
class Themes {

	/**
	 * Wire the category registration hook.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_filter( 'allyworker_abilities', [ $this, 'append' ] );
	}

	/**
	 * Appends Theme abilities to the ability list supplied by the free plugin.
	 *
	 * @since  0.1.0
	 * @param  array<int, mixed> $abilities Ability instances from AllyWorker free.
	 * @return array<int, mixed>            The extended list.
	 */
	public function append( array $abilities ): array {
		foreach ( self::create_theme_abilities() as $ability ) {
			$abilities[] = $ability;
		}
		return $abilities;
	}

	/**
	 * Build the list of theme ability instances for this installation.
	 *
	 * @since 1.0.0
	 * @return AbstractAbility[]
	 */
	private static function create_theme_abilities(): array {
		return [
			// Astra abilities.
			new GetSettings(),
			new UpdateSettings(),
			new GetPageSettings(),
			new SetPageSettings(),
			new FlushCache(),
		];
	}
}
