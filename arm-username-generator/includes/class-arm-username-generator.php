<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core logic for auto-generating sequential membership usernames.
 *
 * Username format: {PREFIX}{PADDED_SEQUENCE_NUMBER}
 * e.g.  LM1036, AM1042, FNM1043   (no padding)
 *       LM01036, AM01042           (padding = 5)
 *
 * A single global counter is shared across ALL membership types so the
 * number part is always strictly ascending regardless of which plan is used.
 *
 * HOW IT WORKS
 * ─────────────
 * 1. When an ARMember AJAX registration request arrives we capture the plan_id
 *    into $pending_plan_id (priority-1 hook, before ARMember processes it).
 * 2. When WordPress calls wp_insert_user() the `insert_user_data` filter lets
 *    us modify user_login *before* the DB write — no post-creation patching.
 * 3. The counter is incremented with a single atomic SQL UPDATE to prevent
 *    race conditions when two users register simultaneously.
 */
class ARM_Username_Generator {

	const OPT_LAST_NUMBER   = 'arm_ugen_last_number';
	const OPT_PLAN_PREFIXES = 'arm_ugen_plan_prefixes';
	const OPT_PADDING       = 'arm_ugen_padding';

	/** Plan ID captured early in the AJAX lifecycle, before user creation. */
	private $pending_plan_id = 0;

	public function __construct() {
		/* ── Admin ─────────────────────────────────────────────────────── */
		add_action( 'admin_menu',            array( $this, 'add_admin_menu' ), 35 );
		add_action( 'admin_post_arm_ugen_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		/* ── Capture plan_id early (priority 1 = before ARMember runs) ── */
		add_action( 'wp_ajax_arm_shortcode_form_ajax_action',             array( $this, 'detect_plan' ), 1 );
		add_action( 'wp_ajax_nopriv_arm_shortcode_form_ajax_action',      array( $this, 'detect_plan' ), 1 );
		/* Also hook the membership setup AJAX action (Configure Plan + Signup Page) */
		add_action( 'wp_ajax_arm_membership_setup_form_ajax_action',      array( $this, 'detect_plan' ), 1 );
		add_action( 'wp_ajax_nopriv_arm_membership_setup_form_ajax_action', array( $this, 'detect_plan' ), 1 );

		/*
		 * ── Inject username INSIDE wp_insert_user, before the DB write ──
		 * This is the critical hook. insert_user_data fires just before the
		 * INSERT statement so the generated login is what actually lands in
		 * wp_users — no post-creation update needed.
		 */
		add_filter( 'insert_user_data', array( $this, 'inject_username' ), 10, 3 );

		/* ── Frontend ───────────────────────────────────────────────────── */
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'wp_ajax_arm_ugen_preview',        array( $this, 'ajax_preview' ) );
		add_action( 'wp_ajax_nopriv_arm_ugen_preview', array( $this, 'ajax_preview' ) );
	}

	/* =========================================================================
	 * Step 1 – Capture plan_id before ARMember processes the registration
	 * ======================================================================= */

	public function detect_plan() {
		/* Try the explicit subscription_plan POST fields first */
		$plan_id = $this->plan_id_from_post();

		/* Fallback: derive plan from arm_form_id via the membership setup table */
		if ( ! $plan_id && ! empty( $_POST['arm_form_id'] ) ) {
			$plan_id = $this->get_plan_from_form_id( absint( $_POST['arm_form_id'] ) );
		}

		if ( $plan_id && $this->get_prefix_for_plan( $plan_id ) !== '' ) {
			$this->pending_plan_id = $plan_id;
		}
	}

	/**
	 * Look up which plan is linked to a given ARM form ID via the membership
	 * setup table.  The setup record stores plan/form associations in a
	 * serialised `arm_setup_modules` column.
	 *
	 * @param  int $form_id
	 * @return int  Plan ID, or 0 if not found.
	 */
	private function get_plan_from_form_id( $form_id ) {
		global $wpdb;
		if ( ! $form_id ) {
			return 0;
		}

		$tbl = $wpdb->prefix . 'arm_membership_setup';

		/* Fetch all active setup records — typically very few rows */
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT arm_setup_modules FROM `{$tbl}` WHERE arm_setup_status = 1"
		);

		if ( ! $rows ) {
			return 0;
		}

		foreach ( $rows as $row ) {
			$modules = maybe_unserialize( $row->arm_setup_modules );
			if ( ! is_array( $modules ) ) {
				continue;
			}

			$forms = isset( $modules['forms'] ) ? (array) $modules['forms'] : array();
			if ( ! in_array( $form_id, array_map( 'intval', $forms ), true ) ) {
				continue;
			}

			$plans = isset( $modules['plans'] ) ? (array) $modules['plans'] : array();
			if ( ! empty( $plans ) ) {
				return (int) reset( $plans );
			}
		}

		return 0;
	}

	/** Read plan ID from POST (tries primary and fallback field names). */
	private function plan_id_from_post() {
		if ( ! empty( $_POST['subscription_plan'] ) ) {
			return absint( $_POST['subscription_plan'] );
		}
		if ( ! empty( $_POST['_subscription_plan'] ) ) {
			return absint( $_POST['_subscription_plan'] );
		}
		return 0;
	}

	/* =========================================================================
	 * Step 2 – inject_username: called by insert_user_data filter
	 *          (fires inside wp_insert_user, BEFORE the SQL INSERT)
	 * ======================================================================= */

	/**
	 * Replace whatever user_login was submitted with the auto-generated one.
	 *
	 * @param  array    $data    Data about to be written to wp_users.
	 * @param  bool     $update  True when updating an existing user.
	 * @param  int|null $user_id Null on new-user creation.
	 * @return array
	 */
	public function inject_username( $data, $update, $user_id ) {
		/* Only intercept new-user creation, never profile updates */
		if ( $update ) {
			return $data;
		}

		/* Try flag first; fall back to reading $_POST directly */
		$plan_id = $this->pending_plan_id;
		if ( ! $plan_id ) {
			$plan_id = $this->plan_id_from_post();
		}
		if ( ! $plan_id && ! empty( $_POST['arm_form_id'] ) ) {
			$plan_id = $this->get_plan_from_form_id( absint( $_POST['arm_form_id'] ) );
		}

		if ( ! $plan_id ) {
			return $data;
		}

		$prefix = $this->get_prefix_for_plan( $plan_id );
		if ( $prefix === '' ) {
			return $data;
		}

		$new_username = $this->generate_next_username( $prefix );

		$data['user_login']    = $new_username;
		$data['user_nicename'] = sanitize_title( $new_username );

		/* Reset flag so no other insert in the same request is affected */
		$this->pending_plan_id = 0;

		return $data;
	}

	/* =========================================================================
	 * Username generation – atomic counter
	 * ======================================================================= */

	/**
	 * Atomically increment the global counter and return the new username.
	 * Skips already-taken usernames (handles manual imports, edge cases).
	 *
	 * @param  string $prefix
	 * @return string
	 */
	private function generate_next_username( $prefix ) {
		global $wpdb;
		$attempts = 0;

		do {
			/*
			 * Atomically capture the current counter value AND advance it in
			 * one SQL round-trip using MySQL's LAST_INSERT_ID(expr) trick:
			 *   - LAST_INSERT_ID(old_value) stores old_value in the session's
			 *     last_insert_id and returns it, so option_value becomes old+1
			 *     while LAST_INSERT_ID() still holds the original value.
			 * This means the stored counter is always "last number used", and
			 * the username gets exactly the number the admin sees in settings.
			 */
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options}
					 SET    option_value = LAST_INSERT_ID( CAST(option_value AS UNSIGNED) ) + 1
					 WHERE  option_name  = %s",
					self::OPT_LAST_NUMBER
				)
			);
			wp_cache_delete( self::OPT_LAST_NUMBER, 'options' );
			/* LAST_INSERT_ID() returns the value that was stored BEFORE the +1 */
			$number   = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
			$username = $prefix . $this->format_number( $number );
			$attempts++;
		} while ( username_exists( $username ) && $attempts < 50 );

		return $username;
	}

	/**
	 * Apply zero-padding to the sequence number.
	 * Padding = 4 → 1 becomes "0001", 102 becomes "0102", 1042 becomes "1042".
	 *
	 * @param  int $number
	 * @return string
	 */
	private function format_number( $number ) {
		$padding = (int) get_option( self::OPT_PADDING, 0 );
		if ( $padding > 0 ) {
			return str_pad( (string) $number, $padding, '0', STR_PAD_LEFT );
		}
		return (string) $number;
	}

	/* =========================================================================
	 * Helpers
	 * ======================================================================= */

	/** Return the prefix for a plan, or '' if the plan has no prefix set. */
	public function get_prefix_for_plan( $plan_id ) {
		$map = get_option( self::OPT_PLAN_PREFIXES, array() );
		return isset( $map[ (int) $plan_id ] ) ? (string) $map[ (int) $plan_id ] : '';
	}

	/** Non-consuming preview: return what the next username WOULD be. */
	public function peek_next_username( $plan_id ) {
		$prefix = $this->get_prefix_for_plan( (int) $plan_id );
		if ( $prefix === '' ) {
			return false;
		}
		/*
		 * Counter semantics: the stored value IS the next number to allot.
		 * After a real generation, the counter already advanced so this
		 * read gives the correct "next" value without adding 1.
		 */
		$number  = (int) get_option( self::OPT_LAST_NUMBER, 0 );
		$padding = (int) get_option( self::OPT_PADDING, 0 );
		$formatted = $padding > 0 ? str_pad( $number, $padding, '0', STR_PAD_LEFT ) : (string) $number;
		return $prefix . $formatted;
	}

	/**
	 * Suggest a short uppercase prefix from a plan name.
	 * Takes the first letter of each word: "Lifetime Member" → "LM".
	 *
	 * @param  string $name  Plan name.
	 * @return string        Uppercase initials, max 10 characters.
	 */
	public static function suggest_prefix( $name ) {
		$words  = preg_split( '/[\s\-_]+/', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		$prefix = '';
		foreach ( $words as $word ) {
			$prefix .= strtoupper( substr( $word, 0, 1 ) );
		}
		return substr( $prefix, 0, 10 );
	}

	/* =========================================================================
	 * Admin Menu & Settings
	 * ======================================================================= */

	public function add_admin_menu() {
		add_submenu_page(
			'arm_manage_members',
			__( 'Username Generator', 'arm-username-generator' ),
			__( 'Username Generator', 'arm-username-generator' ),
			'manage_options',
			'arm_username_generator',
			array( $this, 'render_settings_page' )
		);
	}

	public function render_settings_page() {
		require ARM_UGEN_DIR . 'admin/views/page-settings.php';
	}

	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'arm-username-generator' ) );
		}
		check_admin_referer( 'arm_ugen_save_settings' );

		/* Last allotted number */
		$last = isset( $_POST['arm_ugen_last_number'] ) ? absint( $_POST['arm_ugen_last_number'] ) : 0;
		update_option( self::OPT_LAST_NUMBER, $last );

		/* Padding */
		$padding = isset( $_POST['arm_ugen_padding'] ) ? absint( $_POST['arm_ugen_padding'] ) : 0;
		update_option( self::OPT_PADDING, min( $padding, 10 ) );

		/* Plan → prefix map */
		$raw = isset( $_POST['arm_ugen_prefixes'] ) && is_array( $_POST['arm_ugen_prefixes'] )
			? wp_unslash( $_POST['arm_ugen_prefixes'] )
			: array();

		$map = array();
		foreach ( $raw as $plan_id => $prefix ) {
			$plan_id = absint( $plan_id );
			$prefix  = strtoupper( sanitize_text_field( trim( $prefix ) ) );
			if ( $plan_id > 0 && $prefix !== '' ) {
				$map[ $plan_id ] = $prefix;
			}
		}
		update_option( self::OPT_PLAN_PREFIXES, $map );

		wp_redirect( add_query_arg( array( 'page' => 'arm_username_generator', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* =========================================================================
	 * Assets
	 * ======================================================================= */

	public function enqueue_admin_assets( $hook ) {
		if ( strpos( $hook, 'arm_username_generator' ) === false ) {
			return;
		}
		wp_enqueue_style(  'arm-ugen-admin', ARM_UGEN_URL . 'admin/css/admin.css',   array(), ARM_UGEN_VERSION );
		wp_enqueue_script( 'arm-ugen-admin', ARM_UGEN_URL . 'admin/js/admin.js', array( 'jquery' ), ARM_UGEN_VERSION, true );
	}

	/**
	 * Always enqueue the frontend script on public pages — ARM forms can appear
	 * via widgets, page builders, or dynamic loading, so PHP-side detection is
	 * unreliable. The script is small and exits early if no ARM form is found.
	 */
	public function enqueue_frontend_assets() {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_style(  'arm-ugen-frontend', ARM_UGEN_URL . 'admin/css/frontend.css', array(), ARM_UGEN_VERSION );
		wp_enqueue_script( 'arm-ugen-frontend', ARM_UGEN_URL . 'admin/js/frontend.js', array( 'jquery' ), ARM_UGEN_VERSION, true );

		/* Build per-plan preview data */
		$plan_map = get_option( self::OPT_PLAN_PREFIXES, array() );
		$previews = array();
		foreach ( $plan_map as $pid => $prefix ) {
			$preview = $this->peek_next_username( (int) $pid );
			if ( $preview !== false ) {
				$previews[ $pid ] = $preview;
			}
		}

		wp_localize_script(
			'arm-ugen-frontend',
			'armUgen',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'arm_ugen_preview' ),
				'planPreviews' => $previews,
				'planPrefixes' => $plan_map,
				'padding'      => (int) get_option( self::OPT_PADDING, 0 ),
				'lastNumber'   => (int) get_option( self::OPT_LAST_NUMBER, 0 ),
				'readonlyMsg'  => __( 'Username is auto-generated and cannot be changed.', 'arm-username-generator' ),
			)
		);
	}

	/* =========================================================================
	 * AJAX: preview endpoint
	 * ======================================================================= */

	public function ajax_preview() {
		check_ajax_referer( 'arm_ugen_preview', 'nonce' );

		$plan_id  = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
		$username = $plan_id ? $this->peek_next_username( $plan_id ) : false;

		if ( $username === false ) {
			wp_send_json_error( array( 'message' => 'No prefix configured for this plan.' ) );
		}
		wp_send_json_success( array( 'username' => $username ) );
	}

	/* =========================================================================
	 * Static helpers for the settings view
	 * ======================================================================= */

	public static function get_all_plans() {
		global $wpdb, $ARMemberLite;
		$tbl = isset( $ARMemberLite->tbl_arm_subscription_plans )
			? $ARMemberLite->tbl_arm_subscription_plans
			: $wpdb->prefix . 'arm_subscription_plans';

		$rows = $wpdb->get_results(
			"SELECT arm_subscription_plan_id, arm_subscription_plan_name FROM `{$tbl}` ORDER BY arm_subscription_plan_name ASC" // phpcs:ignore
		);

		$plans = array();
		if ( $rows ) {
			foreach ( $rows as $row ) {
				$plans[ (int) $row->arm_subscription_plan_id ] = $row->arm_subscription_plan_name;
			}
		}
		return $plans;
	}
}
