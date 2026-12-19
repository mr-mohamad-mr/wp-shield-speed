<?php
/**
 * REST API under /wp-json/wp-shield-speed/v1.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Rest;

use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\FixResult;
use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanInProgressException;
use WPShieldSpeed\Scan\ScanStore;
use WPShieldSpeed\Settings\Options;

/**
 * Every route requires the plugin capability (manage_options by default).
 * Cookie-authenticated requests also need the wp_rest nonce, which core checks.
 */
final class RestController implements ModuleInterface {

	public const NAMESPACE = 'wp-shield-speed/v1';

	/**
	 * Constructor.
	 *
	 * @param CheckRegistry  $registry Checks.
	 * @param FixService     $fixer    Fixes.
	 * @param ScanEngine     $engine   Scan engine.
	 * @param ScanStore      $store    Scan history.
	 * @param Options        $options  Settings.
	 * @param PageCacheStore $cache    Page cache.
	 * @param DbCleaner      $db       Database cleanup.
	 */
	public function __construct(
		private CheckRegistry $registry,
		private FixService $fixer,
		private ScanEngine $engine,
		private ScanStore $store,
		private Options $options,
		private PageCacheStore $cache,
		private DbCleaner $db
	) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'rest';
	}

	/** {@inheritDoc} */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Capability required for every route.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to use WP Shield & Speed.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'wpss_capability', 'manage_options' );
	}

	/**
	 * Permission callback.
	 *
	 * @return true|\WP_Error
	 */
	public function permission() {
		if ( current_user_can( self::capability() ) ) {
			return true;
		}
		return new \WP_Error(
			'wpss_forbidden',
			__( 'You are not allowed to manage WP Shield & Speed.', 'wp-shield-speed' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$perm = array( $this, 'permission' );

		register_rest_route(
			self::NAMESPACE,
			'/scans',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_scans' ),
					'permission_callback' => $perm,
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'run_scan' ),
					'permission_callback' => $perm,
					'args'                => array(
						'type' => array(
							'type'    => 'string',
							'enum'    => ScanEngine::TYPES,
							'default' => 'full',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/scans/latest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'latest_scan' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/scans/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_scan' ),
				'permission_callback' => $perm,
				'args'                => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/checks',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_checks' ),
				'permission_callback' => $perm,
				'args'                => array(
					'category' => array(
						'type' => 'string',
						'enum' => array( CheckInterface::CATEGORY_SECURITY, CheckInterface::CATEGORY_PERFORMANCE ),
					),
					'run'      => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		foreach ( array( 'fix', 'revert' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/checks/(?P<id>[a-z][a-z0-9_]{1,63})/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'fix' === $action ? 'apply_fix' : 'revert_fix' ),
					'permission_callback' => $perm,
				)
			);
		}

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => $perm,
					// Validated against the settings schema: a bad value is a 400 naming the param, never a silent default.
					'args'                => self::settings_args(),
				),
				'schema' => array( $this, 'settings_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'cache_stats' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/cache/flush',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'flush_cache' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/database',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'database_stats' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/database/clean',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clean_database' ),
				'permission_callback' => $perm,
				'args'                => array(
					'items' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type' => 'string',
							'enum' => DbCleaner::ITEMS,
						),
					),
				),
			)
		);
	}

	/**
	 * POST /settings arguments: every setting optional, typed and bounded.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function settings_args(): array {
		$args = array();
		foreach ( Options::json_schema() as $key => $property ) {
			unset( $property['default'] ); // A missing key means "leave it as it is".
			$args[ $key ] = $property + array( 'required' => false );
		}
		return $args;
	}

	/**
	 * JSON Schema for the settings resource (returned on OPTIONS /settings).
	 *
	 * @return array<string, mixed>
	 */
	public function settings_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'wpss-settings',
			'type'       => 'object',
			'properties' => Options::json_schema(),
		);
	}

	/**
	 * GET /scans.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_scans( $request ): \WP_REST_Response {
		$page     = (int) $request->get_param( 'page' );
		$per_page = (int) $request->get_param( 'per_page' );
		$result   = $this->store->paginate( $page, $per_page );

		$response = new \WP_REST_Response( $result['items'], 200 );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / max( 1, $per_page ) ) ) );
		return $response;
	}

	/**
	 * POST /scans.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_scan( $request ) {
		try {
			$report = $this->engine->run( (string) $request->get_param( 'type' ), 'rest' );
		} catch ( ScanInProgressException $e ) {
			return new \WP_Error( 'wpss_scan_running', $e->getMessage(), array( 'status' => 409 ) );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'wpss_scan_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
		return new \WP_REST_Response( $report->to_array(), 201 );
	}

	/**
	 * GET /scans/latest.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function latest_scan() {
		$scan = $this->store->latest_completed();
		if ( null === $scan ) {
			return new \WP_Error( 'wpss_no_scans', __( 'No completed scans yet.', 'wp-shield-speed' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( $this->with_findings( $scan ), 200 );
	}

	/**
	 * GET /scans/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_scan( $request ) {
		$scan = $this->store->find( (int) $request->get_param( 'id' ) );
		if ( null === $scan ) {
			return new \WP_Error( 'wpss_scan_not_found', __( 'Scan not found.', 'wp-shield-speed' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( $this->with_findings( $scan ), 200 );
	}

	/**
	 * GET /checks.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_checks( $request ): \WP_REST_Response {
		$category = $request->get_param( 'category' );
		$run      = (bool) $request->get_param( 'run' );
		$items    = array();
		foreach ( $this->registry->all( is_string( $category ) ? $category : null ) as $check ) {
			$item = array(
				'id'       => $check->id(),
				'title'    => $check->title(),
				'category' => $check->category(),
				'severity' => $check->severity()->value,
				'fixable'  => $check instanceof FixableInterface,
			);
			if ( $run ) {
				$item['result'] = Finding::from_result( $check, $this->registry->run_one( $check ) )->to_array();
			}
			$items[] = $item;
		}
		return new \WP_REST_Response( $items, 200 );
	}

	/**
	 * POST /checks/{id}/fix.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply_fix( $request ) {
		return $this->fix_response( (string) $request->get_param( 'id' ), $this->fixer->apply( (string) $request->get_param( 'id' ) ) );
	}

	/**
	 * POST /checks/{id}/revert.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function revert_fix( $request ) {
		return $this->fix_response( (string) $request->get_param( 'id' ), $this->fixer->revert( (string) $request->get_param( 'id' ) ) );
	}

	/**
	 * GET /settings.
	 */
	public function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->options->all(), 200 );
	}

	/**
	 * POST /settings. Accepts a partial map; unknown keys are ignored and
	 * invalid values fall back to defaults through the Options schema.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_settings( $request ) {
		$values = $request->get_json_params();
		if ( ! is_array( $values ) || array() === $values ) {
			$values = $request->get_body_params();
		}
		if ( ! is_array( $values ) || array() === $values ) {
			return new \WP_Error( 'wpss_no_settings', __( 'Send the settings to change as a JSON object.', 'wp-shield-speed' ), array( 'status' => 400 ) );
		}
		$unknown = array_values( array_diff( array_keys( $values ), Options::keys() ) );
		$saved   = $this->options->update( $values );
		return new \WP_REST_Response(
			array(
				'settings' => $saved,
				'ignored'  => $unknown,
			),
			200
		);
	}

	/**
	 * GET /cache.
	 */
	public function cache_stats(): \WP_REST_Response {
		return new \WP_REST_Response(
			array_merge( array( 'enabled' => (bool) $this->options->get( 'cache.enabled' ) ), $this->cache->stats() ),
			200
		);
	}

	/**
	 * POST /cache/flush.
	 */
	public function flush_cache(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'deleted' => $this->cache->flush() ), 200 );
	}

	/**
	 * GET /database.
	 */
	public function database_stats(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'items'    => $this->db->stats(),
				'autoload' => $this->db->autoload_report(),
			),
			200
		);
	}

	/**
	 * POST /database/clean.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function clean_database( $request ): \WP_REST_Response {
		$items = array_map( 'strval', (array) $request->get_param( 'items' ) );
		return new \WP_REST_Response( array( 'deleted' => $this->db->clean( $items ) ), 200 );
	}

	/**
	 * Scan row plus findings.
	 *
	 * @param array<string, mixed> $scan Scan row.
	 * @return array<string, mixed>
	 */
	private function with_findings( array $scan ): array {
		$scan['findings'] = array_map( static fn( Finding $f ) => $f->to_array(), $this->store->findings( (int) $scan['id'] ) );
		return $scan;
	}

	/**
	 * Response for a fix action.
	 *
	 * @param string    $id     Check id.
	 * @param FixResult $result Outcome.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function fix_response( string $id, FixResult $result ) {
		if ( ! $this->registry->has( $id ) ) {
			return new \WP_Error( 'wpss_check_not_found', $result->message, array( 'status' => 404 ) );
		}
		if ( ! $result->success ) {
			return new \WP_Error( 'wpss_fix_failed', $result->message, array( 'status' => 422 ) );
		}
		$check = $this->registry->get( $id );
		return new \WP_REST_Response(
			array(
				'id'      => $id,
				'success' => true,
				'message' => $result->message,
				'result'  => null === $check ? null : Finding::from_result( $check, $this->registry->run_one( $check ) )->to_array(),
			),
			200
		);
	}
}
