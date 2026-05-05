<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$plans       = ARM_Username_Generator::get_all_plans();
$saved_map   = get_option( ARM_Username_Generator::OPT_PLAN_PREFIXES, array() );
$last_number = (int) get_option( ARM_Username_Generator::OPT_LAST_NUMBER, 0 );
$padding     = (int) get_option( ARM_Username_Generator::OPT_PADDING, 0 );
$updated     = isset( $_GET['updated'] ) && $_GET['updated'] === '1';

/* Demo prefix: use first configured prefix, else suggest from first plan name */
$demo_prefix = '';
foreach ( $saved_map as $pfx ) {
	if ( $pfx !== '' ) { $demo_prefix = $pfx; break; }
}
if ( $demo_prefix === '' && ! empty( $plans ) ) {
	$demo_prefix = ARM_Username_Generator::suggest_prefix( reset( $plans ) );
}
if ( $demo_prefix === '' ) { $demo_prefix = 'XX'; }
?>
<div class="wrap arm-ugen-wrap">
	<h1><?php esc_html_e( 'Username Generator Settings', 'arm-username-generator' ); ?></h1>

	<?php if ( $updated ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Settings saved successfully.', 'arm-username-generator' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="arm-ugen-intro">
		<p>
			<?php esc_html_e( 'Assign a prefix to each membership plan. When a member registers, a username is automatically generated using the plan prefix and the current sequence number.', 'arm-username-generator' ); ?>
		</p>
		<p>
			<strong><?php esc_html_e( 'Example (no padding):', 'arm-username-generator' ); ?></strong>
			<code>LM1041 → AM1042 → FNM1043 → LM1044</code>
			&nbsp;&nbsp;
			<strong><?php esc_html_e( 'Example (padding = 5):', 'arm-username-generator' ); ?></strong>
			<code>LM01041 → AM01042 → FNM01043</code>
		</p>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'arm_ugen_save_settings' ); ?>
		<input type="hidden" name="action" value="arm_ugen_save_settings">

		<!-- ================================================================
		     Counter + Padding
		     ============================================================== -->
		<div class="arm-ugen-card">
			<h2><?php esc_html_e( 'Sequence Settings', 'arm-username-generator' ); ?></h2>

			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="arm_ugen_last_number"><?php esc_html_e( 'Last Allotted Number', 'arm-username-generator' ); ?></label>
					</th>
					<td>
						<input
							type="number"
							id="arm_ugen_last_number"
							name="arm_ugen_last_number"
							value="<?php echo esc_attr( $last_number ); ?>"
							min="0"
							step="1"
							class="small-text"
						>
						<p class="description">
							<?php
							printf(
								/* translators: %d = the number that will be used for the next username */
								esc_html__( 'This is the last number that was allotted. The next registration will use number %d and this counter will advance automatically.', 'arm-username-generator' ),
								$last_number + 1
							);
							?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="arm_ugen_padding"><?php esc_html_e( 'Number Padding', 'arm-username-generator' ); ?></label>
					</th>
					<td>
						<input
							type="number"
							id="arm_ugen_padding"
							name="arm_ugen_padding"
							value="<?php echo esc_attr( $padding ); ?>"
							min="0"
							max="10"
							step="1"
							class="small-text"
						>
						<p class="description">
							<?php esc_html_e( 'Minimum digits for the number part. 0 = no padding (1, 42, 1042). 4 = zero-pad to 4 digits (0001, 0042, 1042).', 'arm-username-generator' ); ?>
						</p>
						<p class="arm-ugen-padding-demo">
							<?php esc_html_e( 'Preview:', 'arm-username-generator' ); ?>
							<code id="arm_ugen_padding_demo"><?php
								$demo = $padding > 0
									? str_pad( $last_number + 1, $padding, '0', STR_PAD_LEFT )
									: (string) ( $last_number + 1 );
								echo esc_html( $demo_prefix . $demo );
							?></code>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<!-- ================================================================
		     Plan → Prefix mapping
		     ============================================================== -->
		<div class="arm-ugen-card">
			<h2><?php esc_html_e( 'Plan Prefix Configuration', 'arm-username-generator' ); ?></h2>

			<?php if ( empty( $plans ) ) : ?>
				<p class="arm-ugen-notice-warn">
					<?php esc_html_e( 'No subscription plans found. Please create plans in ARMember first.', 'arm-username-generator' ); ?>
				</p>
			<?php else : ?>
				<p class="description">
					<?php esc_html_e( 'Set the prefix for each plan. Prefixes are pre-filled based on plan name initials — update them as needed and save. Leave a prefix blank to skip auto-username generation for that plan.', 'arm-username-generator' ); ?>
				</p>

				<table class="widefat arm-ugen-plan-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plan Name', 'arm-username-generator' ); ?></th>
							<th><?php esc_html_e( 'Prefix', 'arm-username-generator' ); ?></th>
							<th><?php esc_html_e( 'Next Username Preview', 'arm-username-generator' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $plans as $plan_id => $plan_name ) :
						$prefix    = isset( $saved_map[ $plan_id ] ) ? $saved_map[ $plan_id ] : '';
						$suggested = ARM_Username_Generator::suggest_prefix( $plan_name );
						$num_str   = $padding > 0
							? str_pad( $last_number + 1, $padding, '0', STR_PAD_LEFT )
							: (string) ( $last_number + 1 );
						$preview   = $prefix !== '' ? $prefix . $num_str : ( $suggested !== '' ? $suggested . $num_str : '—' );
					?>
						<tr>
							<td>
								<strong><?php echo esc_html( $plan_name ); ?></strong>
								<span class="arm-ugen-plan-id">(ID: <?php echo esc_html( $plan_id ); ?>)</span>
							</td>
							<td>
								<input
									type="text"
									name="arm_ugen_prefixes[<?php echo esc_attr( $plan_id ); ?>]"
									value="<?php echo esc_attr( $prefix ); ?>"
									placeholder="<?php echo esc_attr( $suggested ); ?>"
									maxlength="10"
									class="arm-ugen-prefix-input"
									data-plan-id="<?php echo esc_attr( $plan_id ); ?>"
									data-suggested="<?php echo esc_attr( $suggested ); ?>"
								>
							</td>
							<td class="arm-ugen-preview-cell" id="preview_<?php echo esc_attr( $plan_id ); ?>">
								<code><?php echo esc_html( $preview ); ?></code>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<?php submit_button( __( 'Save Settings', 'arm-username-generator' ) ); ?>
	</form>
</div>
