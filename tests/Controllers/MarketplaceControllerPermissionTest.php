<?php
/**
 * Tests that the subscription and pending-purchase actions need manage_options.
 *
 * Runs in the same harness as MarketplaceControllerLicenseTest.
 */

namespace Groupone\Marketplace\Tests\Controllers;

use PHPUnit\Framework\TestCase;
use Groupone\Marketplace\Controllers\MarketplaceController;
use Brain\Monkey;
use Brain\Monkey\Functions;

class MarketplaceControllerPermissionTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/tmp/wordpress/' );
		}

		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'wp_parse_args' )->alias( static fn( $args, $defaults ) => array_merge( (array) $defaults, (array) $args ) );
		Functions\when( 'check_ajax_referer' )->justReturn( 1 );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @dataProvider actions
	 */
	public function test_action_is_refused_without_manage_options( string $method ): void {
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );
		// WordPress ends the request here.
		Functions\when( 'wp_send_json_error' )->alias(
			static function ( $data ) {
				throw new \RuntimeException( $data['message'] );
			}
		);

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Permission denied' );

		( new MarketplaceController( [ 'brand' => 'test' ] ) )->$method();
	}

	public function test_administrator_is_not_refused(): void {
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );
		Functions\when( 'get_option' )->justReturn( [ 'saved' ] );
		Functions\expect( 'wp_send_json_error' )->never();
		Functions\expect( 'wp_send_json_success' )->once()->with( [ 'saved' ] );

		( new MarketplaceController( [ 'brand' => 'test' ] ) )->ajax_get_pending_procurements();
		$this->addToAssertionCount( 1 );
	}

	public static function actions(): array {
		return [
			[ 'ajax_save_pending_procurement' ],
			[ 'ajax_get_pending_procurements' ],
			[ 'ajax_clear_pending_procurement' ],
			[ 'ajax_save_pending_cancellation' ],
			[ 'ajax_clear_pending_cancellation' ],
			[ 'ajax_clear_subscription_list' ],
			[ 'cancel_subscriptions' ],
			[ 'ajax_unsubscribe' ],
		];
	}
}
