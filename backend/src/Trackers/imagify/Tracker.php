<?php
namespace Groupone\Marketplace\Trackers\Imagify;

use Groupone\Marketplace\Trackers\AbstractPluginTracker;

// Must be loaded here at file scope so PartnerBridge can extend \Imagify_Partner.
// PHP resolves parent classes at compile time (when this file is required),
// not at the point where PartnerBridge is instantiated.
if ( ! class_exists( 'Imagify_Partner' ) ) {
	require_once __DIR__ . '/class-imagify-partner.php';
}

/**
 * Marketplace tracker for the Imagify plugin.
 *
 * Auto-discovered by MarketplaceController via convention:
 *   Trackers/imagify/Tracker.php
 *
 * Stores the Imagify partner ID for the brand in the WordPress options table
 * so Imagify knows the install originated from that brand's Marketplace.
 */
class Tracker extends AbstractPluginTracker {

	/**
	 * Marketplace brand => partner ID registered with Imagify.
	 *
	 * The partner ID is not always the same string as the Marketplace brand
	 * (the one.com plugin has always registered itself as 'one' while its
	 * Marketplace brand is 'onecom'), so it is mapped explicitly. A brand that
	 * is not listed here has no partner ID agreed with Imagify and is not
	 * tracked, rather than being recorded under an unregistered ID.
	 *
	 * @var array<string,string>
	 */
	const PARTNER_IDS = array(
		'onecom' => 'one',
	);

	/**
	 * {@inheritdoc}
	 */
	public function onInstall( string $slug, string $brand ): void {
		$partner_id = self::PARTNER_IDS[ $brand ] ?? '';

		if ( '' === $partner_id ) {
			error_log( '[Marketplace] Imagify tracker: no partner ID for brand "' . $brand . '", skipping install tracking for "' . $slug . '".' );
			return;
		}

		// Skip if the user already has an active Imagify API key —
		// existing customers don't need partner attribution.
		if ( \Imagify_Partner::has_imagify_api_key() ) {
			return;
		}

		$bridge = new PartnerBridge( $partner_id );
		$bridge->record_partner();
	}

	// onActivate() not needed for Imagify — inherits no-op from AbstractPluginTracker.
}

/**
 * Thin bridge that exposes Imagify_Partner::store_partner() as a public method.
 *
 * @internal — use Tracker, not this class directly.
 */
class PartnerBridge extends \Imagify_Partner {

	/**
	 * Persist the partner identifier in the database.
	 */
	public function record_partner(): void {
		self::store_partner( $this->get_partner() );
	}
}
