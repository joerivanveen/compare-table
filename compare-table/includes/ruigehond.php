<?php

declare( strict_types=1 );

namespace {
	defined( 'ABSPATH' ) || die();

	if ( WP_DEBUG ) { // When debug display the errors generated during activation (if any).
		if ( false === function_exists( 'ruigehond_activation_error' ) ) {
			function ruigehond_activation_error() {
				if ( ( $contents = ob_get_contents() ) ) {
					update_option( 'ruigehond_plugin_error', $contents );
				}
			}

			add_action( 'activated_plugin', 'ruigehond_activation_error' );

			/* Then to display the error message: */
			add_action( 'admin_notices', static function () {
				if ( ( $message = get_option( 'ruigehond_plugin_error' ) ) ) {
					echo '<div class="notice notice-error"><p>', esc_html( $message ), '</p></div>';
				}
				/* Remove or it will persist */
				delete_option( 'ruigehond_plugin_error' );
			} );
		}
	}
}

namespace ruigehond_0_6_1 {

	use stdClass;

	/**
	 * Base class for plugin development, contains useful methods and variables, inherit from this in your plugin
	 */
	class ruigehond {
		public $identifier, $wpdb;
		private $options, $options_checksum;

		public function __construct( string $identifier ) {
			$this->identifier = $identifier; // must be ruigehond###, the unique identifier for this plugin
			register_shutdown_function( array( $this, '__shutdown' ) );
		}

		/**
		 * called on shutdown, saves changed options for this plugin
		 */
		public function __shutdown() {
			// save the options when changed
			if (
				isset( $this->options )
				&& $this->options_checksum !== md5( wp_json_encode( $this->options ) )
			) {
				update_option( $this->identifier, $this->options );
			}
		}

		public function deepClone( $object ) {
			if ( ! is_object( $object ) ) {
				return $object;
			}
			$clone = clone $object;
			foreach ( $object as $key => $value ) {
				if ( is_object( $value ) ) {
					$clone->$key = $this->deepClone( $value );
				} elseif ( is_array( $value ) ) {
					$clone->$key = array_map( array( $this, 'deepClone' ), $value );
				}
			}

			return $clone;
		}

		/**
		 * wrapper for answerObject, to get it from the current namespace
		 *
		 * @param $text
		 * @param $data
		 *
		 * @return answerObject
		 *
		 * @since 0.3.3
		 */
		public function getAnswerObject( $text, $data ): answerObject {
			return new answerObject( $text, $data );
		}

		/**
		 * wrapper for questionObject, to get it from the current namespace
		 *
		 * @param $text
		 *
		 * @return questionObject
		 */
		public function getQuestionObject( $text ): questionObject {
			return new questionObject( $text );
		}

		/**
		 * wrapper for returnObject, to get it from the current namespace
		 *
		 * @param null $errorMessage
		 *
		 * @return returnObject
		 */
		public function getReturnObject( ?string $errorMessage = null ): returnObject {
			return new returnObject( $errorMessage );
		}

		/**
		 * @param $plugin_slug string official slug of the plugin
		 *
		 * @return bool whether on (one of) the settings page(s) of this plugin
		 * @since 0.3.4
		 */
		protected function onSettingsPage( string $plugin_slug ): bool {
			if ( isset( $_GET['page'] ) && 0 === strpos( sanitize_title( wp_unslash( $_GET['page'] ) ), $plugin_slug ) ) {
				return true;
			}
			if ( isset( $_POST['option_page'] ) && sanitize_title( wp_unslash( $_POST['option_page'] ) ) === $this->identifier ) {
				return true;
			}

			return false;
		}

		protected function useHttps(): bool {
			if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
				$protocol = wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] );
			} elseif ( isset( $_SERVER['SERVER_PROTOCOL'] ) ) {
				$protocol = wp_unslash( $_SERVER['SERVER_PROTOCOL'] );
			} else {
				$protocol = 'unknown';
			}

			return 0 === stripos( strtolower( $protocol ), 'https' );
		}


		/**
		 * Loads Text Domain for WordPress plugin
		 * NOTE relies on the fact that plugin slug is also the text domain
		 * and the .mo files must be in /languages subfolder
		 *
		 * @param $text_domain string the text domain, which is also the plugin slug as per the rules of WordPress
		 *
		 * @since 0.3.1 added correct plugin domain and directory separator, deprecated old version
		 */
		public function loadTranslations( string $text_domain ) {
			$path = "$text_domain/languages/";
			load_plugin_textdomain( $text_domain, '', $path );
		}

		/**
		 * Floating point numbers have errors that make them ugly and unusable that are not simply fixed by round()ing them
		 * Use floatForHumans to return the intended decimal as a string (floatVal if you want to perform calculations)
		 * Decimal separator is a . as is standard, use number formatting/ str_replace etc. if you want something else
		 *
		 * @param float|null $float will be formatted to be human-readable
		 *
		 * @return string the number is returned as a correctly formatted string
		 *
		 * @since    0.3.2
		 * @added input check in 0.3.3
		 */
		function floatForHumans( ?float $float ): string {
			if ( null === $float || '' === ( $sunk = (string) $float ) ) {
				return '';
			}
			// floating point not accurate... https://stackoverflow.com/questions/4921466/php-rounding-error
			// whenever there is a series of 0's or 9's, format the number for humans that don't care about computer issues
			if ( false !== ( $index = strpos( $sunk, '00000' ) ) ) {
				$sunk = substr( $sunk, 0, $index );
				if ( '.' === substr( $sunk, - 1 ) ) {
					$sunk = substr( $sunk, 0, - 1 );
				}
			}
			if ( false !== ( $index = strpos( $sunk, '99999' ) ) ) {
				$sunk = substr( $sunk, 0, $index );
				if ( '.' === substr( $sunk, - 1 ) ) {
					$sunk = (string) ( (int) $sunk + 1 );
				} else {
					$n    = (int) substr( $sunk, - 1 ); // this can never be nine, so you can add 1 safely
					$sunk = substr( $sunk, 0, - 1 ) . ( $n + 1 );
				}
			}

			return $sunk;
		}

		/**
		 * @param $key string the option name you request the value of
		 * @param $default mixed|null default null: what to return when key doesn't exist
		 *
		 * @return mixed|null the requested value or $default when the option doesn't exist
		 *
		 * @since    0.3.0
		 */
		public function getOption( string $key, $default = null ) {
			$options = $this->getOptions();
			if ( array_key_exists( $key, $options ) ) {
				return $options[ $key ];
			} else {
				return $default;
			}
		}

		/**
		 * @param $key string the option name you will store the value under
		 * @param $value mixed whatever you want to store under the name $key
		 *
		 * @return mixed|null the old value, should you want to do something with it
		 *
		 * @since    0.3.0
		 */
		public function setOption( string $key, $value ) {
			$return_value = $this->getOption( $key );
			// by requesting the old value you are certain $this->options is an array
			$this->options[ $key ] = $value;

			return $return_value;
		}

		/**
		 * Function gets the options for this plugin instance (identified by $this->identifier)
		 * using WordPress get_option and caching the array for further use
		 * It also stores a signature, so ruigehond can auto-update the options upon shutdown
		 *
		 * @return array all the options for $this->identifier as an array, which can be empty
		 *
		 * @since    0.3.0
		 */
		private function getOptions(): array {
			if ( false === isset( $this->options ) ) {
				$temp = get_option( $this->identifier );
				if ( $temp && is_array( $temp ) ) {
					$this->options = $temp;
				} else {
					$this->options = array();
				}
				$this->options_checksum = md5( wp_json_encode( $this->options ) );
			}

			return $this->options;
		}

		/**
		 * Determines if a post, identified by the specified ID, exists
		 * within the WordPress database.
		 *
		 * @param int $id The ID of the post to check
		 *
		 * @return   bool          True if the post exists; otherwise, false.
		 * @since    0.0.0
		 */
		public function postExists( int $id ): bool {
			return is_string( get_post_status( $id ) ); // wp function
		}

		/**
		 * @param string $table_name
		 * @param array $values
		 *
		 * @return int the id of the inserted row, or 0 on failure
		 */
		public function insertDb( string $table_name, array $values ): int {
			global $wpdb;
			$rows_affected = $wpdb->insert( $table_name, $values );
			if ( 1 === $rows_affected ) {
				return $wpdb->insert_id ?: PHP_INT_MAX; // var holds the last inserted id
			} else {
				return 0;
			}
		}

		/**
		 * @param string $table_name
		 * @param array $values
		 * @param array $where
		 *
		 * @return int 0 on failure, > 0 is the insert id, < 0 is the number of rows affected for update
		 * return value will be PHP_INT_MAX when insert succeeded, but there was no id column updated
		 */
		public function upsertDb( string $table_name, array $values, array $where ): int {
			$prepared_values = array( $table_name );
			global $wpdb;
			ob_start();
			echo 'SELECT EXISTS (SELECT 1 FROM %i WHERE 1=1';

			foreach ( $where as $key => $value ) {
				echo ' AND %i = %s';
				$prepared_values[] = $key;
				$prepared_values[] = $value;
				// remove current id from values, so it will not be part of an insert statement later
				if ( 'id' === $key || "{$table_name}_id" === $key ) {
					unset( $values[ $key ] );
				}
			}

			echo ');';

			$row_exists = $wpdb->get_var( $wpdb->prepare( ob_get_clean(), $prepared_values ) );
			if ( $row_exists ) {
				if ( 0 === ( $affected = $wpdb->update( $table_name, $values, $where ) ) ) {
					return - 1;
				}

				return - ( (int) $affected );
			}

			return $this->insertDb( $table_name, $values + $where );
		}

		/**
		 * Uses $create_sql to create a table $table_name, when it does not already exist.
		 * Will die upon an error, so WordPress will display the message and not activate the plugin.
		 *
		 * @param string $table_name
		 * @param string $create_sql
		 *
		 * @return void
		 */
		protected function ensureTable( string $table_name, string $create_sql ): void {
			global $wpdb;
			if ( false === $this->tableExists( $table_name ) ) {
				$wpdb->query( $wpdb->prepare( $create_sql, $table_name ) );
				if ( '' !== ( $error = $wpdb->last_error ) ) {
					echo esc_html( "Ensure table $table_name:\n" );
					die( esc_html( $error ) );
				}
			}
		}

		protected function tableExists( string $table_name ): bool {
			global $wpdb;

			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s;', $table_name ) ) === $table_name;
		}

		public static function randomString(
			int $length,
			string $key_space = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'
		): string {
			$pieces = [];
			$max    = strlen( $key_space ) - 1;
			for ( $i = 0; $i < $length; ++ $i ) {
				$pieces [] = $key_space[ \random_int( 0, $max ) ];
			}

			return implode( '', $pieces );
		}

		/**
		 * Get the float correctly from a string
		 *
		 * @param $var
		 * @param string $decimal_separator optional, either ‘,’ or ‘.’, default ‘.’
		 * @param float|null $default optional, default to return when conversion of $var is not possible
		 *
		 * @return float|null
		 */
		public static function asFloat( $var, string $decimal_separator = '.', ?float $default = null ): ?float {
			if ( (string) ( $float = (float) $var ) === trim( (string) $var, '0' ) ) {
				return $float;
			} // return correctly formatted vars immediately
			if ( '.' === $decimal_separator ) {
				$var = str_replace( array( ',', ' ' ), '', (string) $var );
			} else {
				$var = str_replace( ',', '.', str_replace( array( '.', ' ' ), '', (string) $var ) );
			}

			// convert to float
			if ( is_numeric( $var ) ) {
				return (float) $var;
			}

			return $default;
		}

		public static function asPrice( $price, string $decimal_separator = '.' ): string {
			$thousands_separator = '.' === $decimal_separator ? ',' : '.';

			return number_format( self::asFloat( $price, $decimal_separator ), 2, $decimal_separator, $thousands_separator );
		}

		public static function getDate( string $value, ?\DateTimeZone $timezone = null ): ?\DateTimeImmutable {
			// parse the date, it should be YYYY-MM-DD HH:MM:SS.milliseconds+timezone diff compared to UTC
			if ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d G:i:s O', $value, $timezone ) ) ) {
				return $dt;
			} elseif ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d\TG:i:s O', $value, $timezone ) ) ) { // official, used by eg Instagram
				return $dt;
			} elseif ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d G:i:s.u O', $value, $timezone ) ) ) {
				return $dt;
			} elseif ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d G:i:s.u', $value, $timezone ) ) ) {
				return $dt;
			} elseif ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d G:i:s', $value, $timezone ) ) ) {
				return $dt;
			} elseif ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d G:i', $value, $timezone ) ) ) {
				return $dt;
			} elseif ( ( $dt = \DateTimeImmutable::createFromFormat( 'Y-m-d', $value, $timezone ) ) ) {
				return $dt->setTime( 12, 0 ); // when no time is given, set in the middle
			}

			//if ($dt === false or array_sum($dt::getLastErrors())) {}
			return null;
		}
	}

	/**
	 * A simple object that can be used as a return value for a method or function
	 * containing not only a success bit / boolean, but also messages, a question with answers and raw data
	 *
	 * External variables are public so they are encoded when you put the object through json_encode
	 */
	class returnObject {

		// public vars will be used by json_encode, private ones will not
		public bool $success, $has_error = false;
		public array $messages, $data = array();
		public questionObject $question;

		/**
		 * Constructs the returnObject with a default success value of false
		 *
		 * @param string|null $errorMessage Optional if you just want to return an error, you can initialize the returnObject as such
		 *
		 * @since   0.2.0
		 */
		public function __construct( ?string $errorMessage = null ) {
			$this->success   = false;
			$this->messages  = [];
			$this->has_error = false;
			if ( isset( $errorMessage ) ) {
				$this->add_message( $errorMessage, 'error' );
			}
		}

		public function get_success(): bool {
			return $this->success;
		}

		/**
		 * sets the public $success value of this return object
		 *
		 * @param bool $success sets the public $success value (true or false)
		 *
		 * @since 0.2.0
		 */
		public function set_success( bool $success ) {
			$this->success = $success;
		}

		/**
		 * add message to the public $messages array
		 *
		 * @param string $messageText Add $string to the messages already in the returnObject
		 * @param string $level Optional, default 'log': indicates type of message: 'log', 'warn' or 'error'
		 *
		 * @since 0.2.0
		 */
		public function add_message( string $messageText, string $level = 'log' ) { // possible levels are 'log', 'warn' and 'error'
			$msg              = new stdClass();
			$msg->text        = $messageText;
			$msg->level       = $level;
			$this->messages[] = $msg;
			if ( 'error' === $level ) {
				$this->has_error = true;
			}
		}

		public function get_messages(): string {
			return implode( "\n", $this->messages );
		}

		/**
		 * set the returnObject's public $data property
		 *
		 * @param mixed $data The public $data property will be set to $data, previous values are discarded
		 *
		 * @since 0.2.0
		 */
		public function set_data( $data ) {
			$this->data += $data;
		}

		public function set_question( $question ) {
			if ( isset( $question ) && $question instanceof questionObject ) {
				$this->question = $question;
			}
		}

		public function has_question(): bool {
			return isset( $this->question );
		}


	}

	class questionObject {
		public string $text;
		public array $answers;

		public function __construct( string $text = '' ) {
			$this->text = $text;
		}

		public function add_answer( $answer ) {
			if ( isset( $answer ) && $answer instanceof answerObject ) {
				$this->answers[] = $answer;
			}
		}

		public function set_text( $text ) {
			$this->text = (string) $text;
		}
	}

	class answerObject {
		public $text, $data;

		public function __construct( $text, $data = null ) {
			$this->text = $text;
			$this->data = $data;
			// if data is null it means javascript doesn't have to send anything back
		}
	}
} // end of namespace ruigehond_0_6_1
