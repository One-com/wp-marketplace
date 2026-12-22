<?php
/**
 * Tests which plugin changes need a network administrator on multisite.
 *
 * Runs in the same harness as MarketplaceControllerLicenseTest.
 */

namespace Groupone\Marketplace\Tests\Services;

use PHPUnit\Framework\TestCase;
use Groupone\Marketplace\Services\PluginService;
use Brain\Monkey;
use Brain\Monkey\Functions;

class PluginServiceNetworkPermissionTest extends TestCase {

	private const FREE = 'seo-by-rank-math/rank-math.php';
	private const PRO  = 'seo-by-rank-math-pro/rank-math-pro.php';

	/** @var string[] Plugin files that were activated or deactivated. */
	private $changed = [];

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/tmp/wordpress/' );
		}
		if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
			define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/marketplace-test-plugins' );
		}

		// The service loads these files; their functions are stubbed below.
		foreach ( [ ABSPATH . 'wp-admin/includes/plugin.php', WP_PLUGIN_DIR . '/x/x.php', WP_PLUGIN_DIR . '/' . self::FREE ] as $file ) {
			if ( ! file_exists( $file ) ) {
				@mkdir( dirname( $file ), 0777, true );
				file_put_contents( $file, "<?php\n" );
			}
		}
	}

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->changed = [];
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'is_wp_error' )->justReturn( false );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @param string[] $site         Files active on the site.
	 * @param string[] $network      Files active on the network.
	 * @param string[] $network_only Installed files that can only run on the network.
	 */
	private function wordpress( bool $multisite, bool $network_admin, array $site, array $network, array $network_only ): void {
		Functions\when( 'is_multisite' )->justReturn( $multisite );
		Functions\when( 'current_user_can' )->alias( static fn( $cap ) => 'manage_network_plugins' !== $cap || $network_admin );
		Functions\when( 'get_plugins' )->justReturn( [ 'x/x.php' => [], self::FREE => [] ] );
		Functions\when( 'is_plugin_active_for_network' )->alias( static fn( $file ) => in_array( $file, $network, true ) );
		Functions\when( 'is_plugin_active' )->alias(
			fn( $file ) => in_array( $file, array_merge( $site, $network ), true ) && ! in_array( $file, $this->changed, true )
		);
		// WordPress reads the plugin file here, so it must exist.
		Functions\when( 'is_network_only_plugin' )->alias(
			function ( $file ) use ( $network_only ) {
				$this->assertFileExists( WP_PLUGIN_DIR . '/' . $file );
				return in_array( $file, $network_only, true );
			}
		);

		$record = function ( $file ) {
			$this->changed[] = $file;
		};
		Functions\when( 'activate_plugin' )->alias( $record );
		Functions\when( 'deactivate_plugins' )->alias( $record );
	}

	/**
	 * @dataProvider refused
	 */
	public function test_site_administrator_is_refused( string $action, string $slug, array $site, array $network, array $network_only ): void {
		$this->wordpress( true, false, $site, $network, $network_only );

		$result = PluginService::$action( $slug );

		$this->assertFalse( $result['success'] );
		$this->assertSame( 'network_admin_required', $result['code'] );
		$this->assertSame( [], $this->changed );
	}

	public static function refused(): array {
		return [
			'deactivate a network-active plugin'       => [ 'deactivate', 'x', [], [ 'x/x.php' ], [] ],
			'deactivate Free while Pro is on network'  => [ 'deactivate', 'seo-by-rank-math', [ self::FREE ], [ self::PRO ], [] ],
			'activate a network-active plugin'         => [ 'activate', 'x', [], [ 'x/x.php' ], [] ],
			'activate a network-only plugin'           => [ 'activate', 'x', [], [], [ 'x/x.php' ] ],
		];
	}

	/**
	 * @dataProvider allowed
	 */
	public function test_change_is_allowed( bool $multisite, bool $network_admin, string $action, string $slug, array $site, array $network, array $network_only, array $changed ): void {
		$this->wordpress( $multisite, $network_admin, $site, $network, $network_only );

		$result = PluginService::$action( $slug );

		$this->assertTrue( $result['success'] );
		$this->assertSame( $changed, $this->changed );
	}

	public static function allowed(): array {
		$x = [ 'x/x.php' ];
		return [
			'site admin activates for the site'              => [ true, false, 'activate', 'x', [], [], [], $x ],
			'site admin deactivates for the site'            => [ true, false, 'deactivate', 'x', $x, [], [], $x ],
			'site admin deactivates a site-active network-only plugin' => [ true, false, 'deactivate', 'x', $x, [], $x, $x ],
			'site admin deactivates Free, Pro not installed' => [ true, false, 'deactivate', 'seo-by-rank-math', [ self::FREE ], [], [], [ self::FREE ] ],
			'network admin deactivates for the network'      => [ true, true, 'deactivate', 'x', [], $x, [], $x ],
			'network admin activates a network-only plugin'  => [ true, true, 'activate', 'x', [], [], $x, $x ],
			'single site activates a network-only plugin'    => [ false, false, 'activate', 'x', [], [], $x, $x ],
		];
	}
}
