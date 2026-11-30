<?php

namespace W4OS\WP;

use W4OS\Views\BlockUnavailable;
use W4OS\Views\Blocks;
use W4OS\Engine\Client\Bundled;
use W4OS\Engine\Client\Engine;
use W4OS\Engine\Client\EngineException;
use W4OS\Views\Contract;

/**
 * How the site reaches its grid, from its settings: the API of the engine of the grid's machine (its address and key), or the engine
 * and the helpers the plugin bundles, on the database of the Robust of a grid described by its login address.
 */
final class Connection {

	/** The settings of the connection (not its secrets). */
	public const OPTION = 'w4os_connection';

	/** The key of the API and the password of the database, never loaded with every page. */
	public const SECRETS = 'w4os_secrets';

	public const DEFAULTS = array(
		'engine'      => 'bundled',
		'api_url'     => '',
		'grid'        => '',
		'helpers_url' => '',
		'login'       => '',
		'db_host'     => '',
		'db_port'     => '',
		'db_name'     => '',
		'db_user'     => '',
		'admin_level' => 100,
		'send_mail'   => true,
		'login_page'  => '',
		'confirm_email' => true,
	);

	private static ?self $instance = null;

	private ?Engine $engine = null;

	private ?Bundled $bundled = null;

	private ?Contract $contract = null;

	/**
	 * @param array<string,mixed>  $settings the settings of the connection
	 * @param array<string,string> $secrets  api_key, db_password
	 */
	public function __construct( private array $settings, private array $secrets ) {
		$this->settings += self::DEFAULTS;
	}

	/** The connection of the site, from its options. */
	public static function get(): self {
		return self::$instance ??= new self( (array) get_option( self::OPTION, array() ), (array) get_option( self::SECRETS, array() ) );
	}

	/**
	 * What the engine the plugin bundles leaves for after its answer (the health of the grid checked again after a change of its
	 * config): done once the page is sent and its visitor freed, when that engine was used at all.
	 */
	public static function finish(): void {
		$bundled = self::$instance?->bundled;
		if ( null === $bundled ) {
			return;
		}
		function_exists( 'fastcgi_finish_request' ) && fastcgi_finish_request();
		try {
			$bundled->finish();
		} catch ( \Throwable $e ) {
			error_log( 'w4os: what the engine left to do after the page was not done: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/** Forgets the connection read (its settings changed). */
	public static function reset(): void {
		self::$instance = null;
		Admin\Layout::reset();
	}

	/** @return array<string,mixed> */
	public function settings(): array {
		return $this->settings;
	}

	/** Whether the settings say how to reach a grid. */
	public function configured(): bool {
		return 'api' === $this->channel() ? '' !== $this->apiKey() : '' !== trim( (string) $this->settings['login'] );
	}

	/**
	 * Which engine the site asks: the API whenever it has its address and key, else the bundled one.
	 *
	 * @return 'api'|'bundled'
	 */
	public function channel(): string {
		$bundled = 'bundled' === $this->settings['engine'];

		return ! $bundled || ( '' !== trim( (string) $this->settings['api_url'] ) && '' !== $this->apiKey() ) ? 'api' : 'bundled';
	}

	private function apiKey(): string {
		return trim( (string) ( $this->secrets['api_key'] ?? '' ) );
	}

	/** The engine: the API of the grid, or the engine the plugin bundles. */
	public function engine(): Engine {
		if ( null !== $this->engine ) {
			return $this->engine;
		}
		if ( 'bundled' === $this->channel() ) {
			$bundled = $this->bundled();
			if ( null !== $bundled ) {
				// Its version is known at once: it is the plugin's own copy
				return $this->engine = new Engine( '', '', $bundled->nick(), static fn ( $method, $url, $headers, $body ) => $bundled->route( $method, $url, $body ), true, Routes::picturesUrl(), class_exists( \W4OS\Engine\Support\Versions::class ) ? \W4OS\Engine\Support\Versions::engine() : null );
			}
		}
		// The version its last answer said, kept from a page to the next: what is kept for a version (its contract) follows it
		$kept = get_option( self::ENGINE_VERSION, '' );

		return $this->engine = new Engine(
			trim( (string) $this->settings['api_url'] ),
			$this->apiKey(),
			trim( (string) $this->settings['grid'] ),
			self::send( ... ),
			assets: Routes::picturesUrl(),
			version: is_string( $kept ) && '' !== $kept ? $kept : null,
			saw: function ( string $version ): void {
				update_option( self::ENGINE_VERSION, $version, false );
				// What was read of another version is read again
				$this->contract = null;
				Admin\Layout::reset();
			}
		);
	}

	/** Whether the plugin has the engine and the helpers it bundles (its vendor folder: the release zip, or composer install). */
	public static function bundles(): bool {
		return class_exists( Bundled::class ) && class_exists( \W4OS\Helpers\Embedded::class );
	}

	/**
	 * The engine and the helpers the plugin bundles, used as libraries: the engine of a site without the API of its grid, and the
	 * helpers of any site that has no others (their blocks). With the API, the grid is the one the engine of its machine describes;
	 * else the one described from its login address. Null when the plugin has no vendor folder.
	 */
	public function bundled(): ?Bundled {
		if ( null !== $this->bundled || ! self::bundles() ) {
			return $this->bundled;
		}
		$port     = trim( (string) $this->settings['db_port'] );
		$settings = array(
			'login'    => trim( (string) $this->settings['login'] ),
			'grid'     => trim( (string) $this->settings['grid'] ),
			// Where the site serves the helpers: the base of the addresses they answer
			'helpers'  => home_url( '/' . Front\Helpers::slug() ),
			'database' => array(
				'host'     => trim( (string) $this->settings['db_host'] ),
				'name'     => trim( (string) $this->settings['db_name'] ),
				'user'     => trim( (string) $this->settings['db_user'] ),
				'password' => (string) ( $this->secrets['db_password'] ?? '' ),
			) + ( '' === $port ? array() : array( 'port' => (int) $port ) ),
		);
		$root     = self::dataFolder();
		$describe = 'api' === $this->channel() ? fn () => $this->described() : null;

		return $this->bundled = new Bundled( $settings, $root, static fn ( string $url ) => self::read( $url ), "$root/cache", new OptionStore(), $describe );
	}

	private function descriptionKey(): string {
		return 'w4os_site_description_' . md5( $this->settings['api_url'] . '|' . $this->settings['grid'] );
	}

	/** Forgets what the engine said of the grid: its settings changed, the helpers of the site read it again. */
	public function forgetDescription(): void {
		delete_transient( $this->descriptionKey() );
	}

	/**
	 * What the engine of the grid's machine says of it for the helpers of a site (its API), kept an hour; the one kept when it
	 * cannot tell, null when there is none.
	 *
	 * @return ?array<string,mixed>
	 */
	private function described(): ?array {
		$key  = $this->descriptionKey();
		$kept = get_transient( $key );
		if ( is_array( $kept ) ) {
			return $kept;
		}
		try {
			$given = $this->engine()->siteDescription();
		} catch ( EngineException ) {
			$given = null;
		}
		if ( is_array( $given ) && array() !== $given ) {
			set_transient( $key, $given, HOUR_IN_SECONDS );
			update_option( 'w4os_site_description', $given, false );

			return $given;
		}
		$last = get_option( 'w4os_site_description', null );

		return is_array( $last ) ? $last : null;
	}

	/**
	 * The folder of the site where the bundled engine writes (the description of its grid, its caches): in the uploads, under a name
	 * that cannot be guessed, closed to the web where the server reads .htaccess.
	 */
	public static function dataFolder(): string {
		$token = (string) get_option( 'w4os_data_token', '' );
		if ( '' === $token ) {
			$token = bin2hex( random_bytes( 12 ) );
			update_option( 'w4os_data_token', $token, false );
		}
		$folder = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . "w4os-$token";
		if ( ! is_dir( $folder ) && wp_mkdir_p( $folder ) ) {
			file_put_contents( "$folder/.htaccess", "Require all denied\n" );
			file_put_contents( "$folder/index.php", "<?php\n// Silence is golden.\n" );
		}

		return $folder;
	}

	/** The option that keeps the version of the engine, as its answers say it (their header X-Engine-Version). */
	public const ENGINE_VERSION = 'w4os_engine_version';

	/** How long the contract of a remote engine that says no version is kept: short, an engine updated describes its admin anew. */
	private const CONTRACT_KEPT = 300;

	/** How long the contract of a version of the engine is kept: another version is read again at once. */
	private const VERSION_KEPT = 86400;

	/**
	 * The contract of the engine (its OpenAPI document): the bundled one's as it is, the API's kept for the version its answers
	 * say, a few minutes for an engine that says none.
	 */
	public function contract(): Contract {
		if ( null !== $this->contract ) {
			return $this->contract;
		}
		if ( 'bundled' === $this->channel() && class_exists( \W4OS\Engine\Api\Contract::class ) ) {
			return $this->contract = new Contract( \W4OS\Engine\Api\Contract::document() );
		}
		$key      = $this->contractKey();
		$document = get_transient( $key );
		if ( ! is_array( $document ) ) {
			try {
				$document = $this->engine()->openapi();
				// Under the version the answer said, which may be another than the one asked for
				array() === $document || set_transient( $this->contractKey(), $document, null === $this->engine()->version() ? self::CONTRACT_KEPT : self::VERSION_KEPT );
			} catch ( EngineException ) {
				$document = array();
			}
		}

		return $this->contract = new Contract( $document );
	}

	private function contractKey(): string {
		return 'w4os_openapi_' . md5( $this->settings['api_url'] . '|' . W4OS_VERSION . '|' . (string) $this->engine()->version() );
	}

	/** Forgets the contract kept: the engine is asked again. */
	public function forgetContract(): void {
		delete_transient( $this->contractKey() );
		$this->contract = null;
		Admin\Layout::reset();
	}

	/**
	 * A block of the helpers of the grid (grid info, search, profile...): made by the bundled helpers, or read at the helpers of the
	 * grid (their address). Its notices to the visitor are kept for the page (Notices).
	 *
	 * @param array<string,mixed> $args
	 * @throws BlockUnavailable when it cannot be made or read
	 */
	public function block( string $name, array $args = array() ): string {
		$asked = Blocks::asked( $name, $args + array( 'lang' => Texts::language() ) );
		if ( null === $asked ) {
			return '';
		}
		[ $name, $args ] = $asked;
		$helpers         = rtrim( trim( (string) $this->settings['helpers_url'] ), '/' );
		$bundled         = '' === $helpers ? $this->bundled() : null;
		$grid            = $bundled?->grid();
		if ( null !== $grid ) {
			$made = \W4OS\Helpers\Embedded::rendered( $grid, $name, $args );
		} elseif ( '' !== $helpers ) {
			$answer = wp_remote_get(
				Blocks::url( $helpers, $name, $args ),
				array(
					'timeout' => 10,
					'headers' => array( 'Accept-Language' => Texts::language() ),
				)
			);
			if ( is_wp_error( $answer ) ) {
				throw new BlockUnavailable( $answer->get_error_message() );
			}
			$headers = array();
			foreach ( wp_remote_retrieve_headers( $answer ) as $header => $value ) {
				$headers[ strtolower( (string) $header ) ] = (array) $value;
			}
			$made = Blocks::answer( (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_body( $answer ), $headers );
		} else {
			throw Blocks::noUrl();
		}
		foreach ( (array) ( $made['notices'] ?? array() ) as $notice ) {
			Notices::add( (string) ( $notice['level'] ?? 'info' ), (string) ( $notice['text'] ?? '' ) );
		}

		return trim( (string) ( $made['html'] ?? '' ) );
	}

	/** Whether the engine mails its links (confirmation, new password); off on a test site, which shows the link instead. */
	public function confirmsEmail(): bool {
		return (bool) $this->settings['confirm_email'];
	}

	/** Whether the site mails (a test site shows the links instead). */
	public function sendsMail(): bool {
		return (bool) $this->settings['send_mail'];
	}

	/** The level from which an avatar manages the grid and the site. */
	public function adminLevel(): int {
		return max( 1, (int) $this->settings['admin_level'] );
	}

	/**
	 * The HTTP client of WordPress, for the engine API.
	 *
	 * @param array<string,string> $headers
	 * @return array{int, string, array<string,list<string>>} the status, the body, the headers
	 */
	public static function send( string $method, string $url, array $headers, ?string $body ): array {
		$answer = wp_remote_request(
			$url,
			array(
				'method'  => $method,
				'headers' => $headers,
				'body'    => $body,
				'timeout' => 'GET' === strtoupper( $method ) ? 15 : 300,
			)
		);
		if ( is_wp_error( $answer ) ) {
			throw new \RuntimeException( esc_html( $answer->get_error_message() ) );
		}
		$read = array();
		foreach ( wp_remote_retrieve_headers( $answer ) as $header => $value ) {
			$read[ strtolower( (string) $header ) ] = (array) $value;
		}

		return array( (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_body( $answer ), $read );
	}

	/** The body at an address, null when it cannot be read. */
	public static function read( string $url ): ?string {
		$answer = wp_remote_get( $url, array( 'timeout' => 5 ) );

		return is_wp_error( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ? null : (string) wp_remote_retrieve_body( $answer );
	}
}
