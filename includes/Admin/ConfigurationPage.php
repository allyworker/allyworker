<?php
/**
 * Configuration page — main landing page of the AllyWorker admin.
 *
 * Step 1 — Enable AI Abilities (on/off toggle + security warning)
 * Step 2 — Application Password (generate inline, list existing, revoke)
 * Step 3 — Connect Your AI Client (paste prompt + per-client JSON snippets)
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\Admin;

/**
 * Class ConfigurationPage
 *
 * @since 1.0.0
 */
final class ConfigurationPage {

	/** AJAX action names. */
	private const AJAX_GENERATE = 'allyworker_generate_app_password';
	private const AJAX_REVOKE   = 'allyworker_revoke_app_password';

	/** Application name used when auto-creating passwords. */
	private const APP_NAME_DEFAULT = 'AllyWorker';

	/**
	 * Register AJAX handlers for the Configuration page.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::AJAX_GENERATE, [ $this, 'ajax_generate_password' ] );
		add_action( 'wp_ajax_' . self::AJAX_REVOKE, [ $this, 'ajax_revoke_password' ] );
	}

	/**
	 * Render the Configuration page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'allyworker' ) );
		}

		self::handle_toggle();

		$enabled      = AdminMenu::are_abilities_enabled();
		$mcp_url      = rest_url( 'mcp/allyworker' );
		$user         = wp_get_current_user();
		$username     = $user->user_login;
		$app_pw_ok    = self::application_passwords_available();
		$site_slug    = sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) ?? 'site' );
		$default_name = 'allyworker-' . $site_slug;

		// Existing application passwords for this user (AllyWorker-generated ones).
		$existing_passwords = self::get_existing_passwords( $user->ID );
		$site_host          = wp_parse_url( home_url(), PHP_URL_HOST ) ?? 'localhost';
		?>

		<div class="allyworker-wrap" id="allyworker-configuration">

			<!-- ── Header ── -->
			<header class="allyworker-top">
				<div class="allyworker-brand">
					<div class="allyworker-brand-mark">
						<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
							<path d="M4 12h4M9 12h6M16 12h4M9 12a3 3 0 106 0 3 3 0 00-6 0z" stroke="#EDEEE8" stroke-width="1.8" stroke-linecap="round"/>
						</svg>
					</div>
					<div>
						<h1>AllyWorker</h1>
						<span class="allyworker-brand-sub"><?php esc_html_e( 'Bridge this WordPress site to an AI agent via MCP', 'allyworker' ); ?></span>
					</div>
				</div>
				<div class="allyworker-status-pill">
					<span class="allyworker-dot <?php echo $enabled ? 'is-on' : 'is-off'; ?>"></span>
					<?php echo $enabled ? esc_html__( 'AI abilities enabled', 'allyworker' ) : esc_html__( 'AI abilities disabled', 'allyworker' ); ?>
				</div>
			</header>

			<!-- ── Connection path ── -->
			<div class="allyworker-signalpath">
				<div class="allyworker-signalpath-caption"><?php esc_html_e( 'Connection path', 'allyworker' ); ?></div>
				<div class="allyworker-nodes">
					<div class="allyworker-node">
						<div class="allyworker-node-icon">
							<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
								<circle cx="12" cy="12" r="9" stroke="#14171C" stroke-width="1.6"/>
								<path d="M3 12h18M12 3c2.5 2.6 3.8 5.7 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.7-3.8-9s1.3-6.4 3.8-9z" stroke="#14171C" stroke-width="1.4"/>
							</svg>
						</div>
						<div class="allyworker-node-label">WordPress</div>
						<div class="allyworker-node-sub"><?php echo esc_html( $site_host ); ?></div>
					</div>
					<div class="allyworker-connector <?php echo $enabled ? '' : 'is-dead'; ?>">
						<svg viewBox="0 0 100 12" preserveAspectRatio="none">
							<path class="allyworker-track" d="M0 6 H100"/>
							<path class="allyworker-pulse" d="M0 6 H100"/>
						</svg>
					</div>
					<div class="allyworker-node">
						<div class="allyworker-node-icon">
							<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
								<rect x="4" y="4" width="16" height="16" rx="4" stroke="#14171C" stroke-width="1.6"/>
								<circle cx="9" cy="12" r="1.3" fill="#14171C"/>
								<circle cx="15" cy="12" r="1.3" fill="#14171C"/>
							</svg>
						</div>
						<div class="allyworker-node-label">AllyWorker</div>
						<div class="allyworker-node-sub"><?php esc_html_e( 'MCP server', 'allyworker' ); ?></div>
					</div>
					<div class="allyworker-connector <?php echo $enabled ? '' : 'is-dead'; ?>">
						<svg viewBox="0 0 100 12" preserveAspectRatio="none">
							<path class="allyworker-track" d="M0 6 H100"/>
							<path class="allyworker-pulse" d="M0 6 H100"/>
						</svg>
					</div>
					<div class="allyworker-node">
						<div class="allyworker-node-icon">
							<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
								<path d="M12 3l2.2 6.2L20 12l-5.8 2.8L12 21l-2.2-6.2L4 12l5.8-2.8L12 3z" stroke="#14171C" stroke-width="1.4" stroke-linejoin="round"/>
							</svg>
						</div>
						<div class="allyworker-node-label"><?php esc_html_e( 'AI client', 'allyworker' ); ?></div>
						<div class="allyworker-node-sub"><?php esc_html_e( 'Claude Code, etc.', 'allyworker' ); ?></div>
					</div>
				</div>
			</div>

			<!-- ── Spine ── -->
			<div class="allyworker-spine">

				<!-- ══ Station 1: Enable AI abilities ══ -->
				<div class="allyworker-station">
					<div class="allyworker-station-led <?php echo $enabled ? 'is-active' : ''; ?>">1</div>
					<div class="allyworker-panel">
						<h2><?php esc_html_e( 'Enable AI abilities', 'allyworker' ); ?></h2>
						<p class="allyworker-panel-desc"><?php esc_html_e( 'Activates the MCP server and registers all AllyWorker abilities so AI agents can connect to this site.', 'allyworker' ); ?></p>

						<form method="post" action="">
							<?php wp_nonce_field( 'allyworker_toggle_abilities', 'allyworker_toggle_nonce' ); ?>
							<input type="hidden" name="allyworker_abilities_toggle" value="1">
							<input type="hidden" name="allyworker_abilities_value" value="<?php echo $enabled ? '0' : '1'; ?>">

							<div class="allyworker-toggle-row">
								<span class="allyworker-toggle-label"><?php esc_html_e( 'AI abilities', 'allyworker' ); ?></span>
								<div class="allyworker-toggle-right">
									<span class="allyworker-toggle-state <?php echo $enabled ? 'is-on' : 'is-off'; ?>">
										<?php echo $enabled ? esc_html__( 'On', 'allyworker' ) : esc_html__( 'Off', 'allyworker' ); ?>
									</span>
									<button type="submit" class="allyworker-switch <?php echo $enabled ? '' : 'is-off'; ?>"
										aria-label="<?php echo $enabled ? esc_attr__( 'Disable AI abilities', 'allyworker' ) : esc_attr__( 'Enable AI abilities', 'allyworker' ); ?>">
									</button>
								</div>
							</div>

							<div class="allyworker-callout">
								<span aria-hidden="true">⚠</span>
								<span>
									<strong><?php esc_html_e( 'Security note —', 'allyworker' ); ?></strong>
									<?php
									// phpcs:disable Generic.Files.LineLength -- long translatable string
									esc_html_e( ' when enabled, an AI agent authenticated with an Application Password can read files on this server, manage sandbox PHP snippets, set WordPress options, and upload files. Abilities can be individually disabled under AllyWorker → Ability Settings. Only enable when you trust the AI client you are connecting.', 'allyworker' );
									// phpcs:enable Generic.Files.LineLength
									?>
								</span>
							</div>

							<?php if ( ! $enabled ) : ?>
							<div class="allyworker-confirm-gate">
								<label class="allyworker-confirm-label">
									<input type="checkbox" name="allyworker_confirm" value="1" required>
									<?php
									// phpcs:disable Generic.Files.LineLength -- long translatable string
									esc_html_e( 'I understand that enabling AI abilities grants a connected AI agent — authenticated with a WordPress Application Password I control — the ability to read server files, manage sandbox PHP snippets, and modify WordPress options. I am enabling this on a site I administer and take responsibility for how it is used.', 'allyworker' );
									// phpcs:enable Generic.Files.LineLength
									?>
								</label>
							</div>
							<?php endif; ?>

							<button type="submit" class="allyworker-btn <?php echo $enabled ? 'allyworker-btn-danger' : 'allyworker-btn-primary'; ?>">
								<?php
								echo $enabled
									? esc_html__( 'Disable AI abilities', 'allyworker' )
									: esc_html__( 'Enable AI abilities', 'allyworker' );
								?>
							</button>
						</form>
					</div>
				</div>

				<!-- ══ Station 2: Application password ══ -->
				<div class="allyworker-station" id="allyworker-step-2" data-step="2"
					<?php echo ! $enabled ? 'style="display:none;"' : ''; ?>>
					<div class="allyworker-station-led <?php echo $enabled ? 'is-active' : ''; ?>">2</div>
					<div class="allyworker-panel">
						<h2><?php esc_html_e( 'Create an application password', 'allyworker' ); ?></h2>
						<p class="allyworker-panel-desc">
							<?php
							// phpcs:disable Generic.Files.LineLength -- long translatable string
							esc_html_e( 'Generate an application password that your AI client will use to authenticate with WordPress. The password is embedded into the connection text in step 3.', 'allyworker' );
							// phpcs:enable Generic.Files.LineLength
							?>
						</p>

						<?php if ( ! $app_pw_ok ) : ?>
							<div class="allyworker-error-notice">
								<strong><?php esc_html_e( 'HTTPS required.', 'allyworker' ); ?></strong>
								<?php esc_html_e( 'Application Passwords transmit credentials over the network. Enable SSL before connecting an AI client.', 'allyworker' ); ?>
								<?php esc_html_e( 'For local development, add to wp-config.php:', 'allyworker' ); ?>
								<code class="allyworker-code">define( 'WP_ENVIRONMENT_TYPE', 'local' );</code>
							</div>
						<?php else : ?>

							<!-- Generated password reveal (hidden until AJAX response) -->
							<div id="allyworker-pw-reveal" style="display:none; margin-bottom:16px;">
								<div class="allyworker-success-strip">
									<?php
									// phpcs:disable Generic.Files.LineLength -- long translatable string
									esc_html_e( '✓ Application password generated. It is now embedded in the connection text in step 3. Save it somewhere safe — it will not be shown in full again.', 'allyworker' );
									// phpcs:enable Generic.Files.LineLength
									?>
								</div>
								<div class="allyworker-pw-display">
									<code id="allyworker-pw-value" class="allyworker-pw-value"></code>
									<button type="button" class="allyworker-btn allyworker-btn-ghost" onclick="allyworkerCopyPassword(this)">
										<?php esc_html_e( 'Copy password only', 'allyworker' ); ?>
									</button>
								</div>
							</div>

							<!-- Generate form -->
							<div id="allyworker-pw-generate-form">
								<?php $has_passwords = ! empty( $existing_passwords ); ?>
								<div class="allyworker-field" id="allyworker-pw-name-wrap"
									<?php echo $has_passwords ? '' : 'style="display:none;"'; ?>>
									<label for="allyworker-pw-name">
										<?php esc_html_e( 'Name', 'allyworker' ); ?>
										<span style="color:var(--allyworker-brick); margin-left:2px;" aria-hidden="true">*</span>
									</label>
									<input type="text" id="allyworker-pw-name"
										placeholder="<?php esc_attr_e( 'e.g. Cursor on laptop, Claude Desktop', 'allyworker' ); ?>"
										maxlength="70">
									<div class="allyworker-hint"><?php esc_html_e( 'A unique label for this credential — one per AI client.', 'allyworker' ); ?></div>
								</div>
								<div style="display:flex; gap:8px; align-items:center;">
									<button type="button" class="allyworker-btn allyworker-btn-primary"
										id="allyworker-pw-generate-btn"
										onclick="allyworkerGeneratePassword(this)">
										<?php esc_html_e( 'Generate application password', 'allyworker' ); ?>
									</button>
									<span id="allyworker-pw-spinner" class="spinner"
										style="float:none; margin:0; display:none;"></span>
								</div>
							</div>

							<hr class="allyworker-hr">

							<!-- Manual password management -->
							<p style="font-size:13px; color:var(--allyworker-ink-soft); line-height:1.6; margin:0 0 14px;">
								<?php
								printf(
									wp_kses_post(
										/* translators: %s: link to the Application Passwords section of the user profile */
										// phpcs:disable Generic.Files.LineLength -- long translatable string
									__( 'Prefer to manage passwords manually? Go to %s, enter a name like <strong>"Claude Code"</strong>, and click <strong>Add New Application Password</strong>. Copy the generated password — it is shown only once.', 'allyworker' )
									// phpcs:enable Generic.Files.LineLength
									),
									'<a class="allyworker-link" href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '" target="_blank">'
									. esc_html__( 'your profile → Application Passwords', 'allyworker' )
									. '</a>'
								);
								?>
							</p>
							<p style="font-size:13px; color:var(--allyworker-ink-soft); margin:0 0 12px;">
								<?php esc_html_e( 'Create one password per AI client so you can revoke access individually.', 'allyworker' ); ?>
							</p>
							<a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"
								class="allyworker-btn allyworker-btn-ghost" target="_blank">
								<?php esc_html_e( 'Go to Application Passwords ↗', 'allyworker' ); ?>
							</a>

							<!-- Existing passwords -->
							<div id="allyworker-pw-existing"
								<?php echo empty( $existing_passwords ) ? 'style="display:none;"' : ''; ?>>
								<div class="allyworker-pw-section-head">
									<?php esc_html_e( 'Manage existing application passwords', 'allyworker' ); ?>
									&nbsp;<b><span id="allyworker-pw-count"><?php echo esc_html( (string) count( $existing_passwords ) ); ?></span></b>
								</div>
								<table class="allyworker-pw-table" id="allyworker-pw-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Name', 'allyworker' ); ?></th>
											<th><?php esc_html_e( 'Created', 'allyworker' ); ?></th>
											<th><?php esc_html_e( 'Last Used', 'allyworker' ); ?></th>
											<th></th>
										</tr>
									</thead>
									<tbody id="allyworker-pw-tbody">
										<?php foreach ( $existing_passwords as $pw ) : ?>
											<tr data-uuid="<?php echo esc_attr( $pw['uuid'] ); ?>">
												<td class="allyworker-pw-table__name">
													<?php echo esc_html( $pw['display_name'] ); ?>
												</td>
												<td class="allyworker-pw-table__meta">
													<?php echo esc_html( $pw['created'] ); ?>
												</td>
												<td class="allyworker-pw-table__meta">
													<?php echo esc_html( $pw['last_used'] ); ?>
												</td>
												<td style="text-align:right;">
													<button type="button"
														class="allyworker-pw-revoke-btn"
														onclick="allyworkerRevokePassword('<?php echo esc_js( $pw['uuid'] ); ?>', this)">
														<?php esc_html_e( 'Revoke', 'allyworker' ); ?>
													</button>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>

						<?php endif; ?>
					</div>
				</div>

				<!-- ══ Station 3: Connect your AI client ══ -->
				<div class="allyworker-station" id="allyworker-step-3" data-step="3" style="display:none;">
					<div class="allyworker-station-led is-active">3</div>
					<div class="allyworker-panel">
						<h2><?php esc_html_e( 'Connect your AI client', 'allyworker' ); ?></h2>
						<p class="allyworker-panel-desc">
							<?php esc_html_e( 'Copy the block below and paste it to your AI agent — it will configure the connection for you.', 'allyworker' ); ?>
						</p>

						<div class="allyworker-callout">
							<span aria-hidden="true">ⓘ</span>
							<span>
								<strong><?php esc_html_e( 'This prompt shares your application password with your AI agent.', 'allyworker' ); ?></strong>
								<?php
								printf(
									wp_kses(
										/* translators: %s: link */
										// phpcs:disable Generic.Files.LineLength -- long translatable string
									__( 'Prefer to keep it private? Use the <button type="button" class="button-link" onclick="allyworkerOpenManualConfig()">manual configuration</button> and paste the snippet into the config file yourself.', 'allyworker' ),
									// phpcs:enable Generic.Files.LineLength
										[
											'button' => [
												'type'    => [],
												'class'   => [],
												'onclick' => [],
											],
										]
									)
								);
								?>
							</span>
						</div>

						<!-- Paste block -->
						<div class="allyworker-paste-block">
							<div class="allyworker-paste-content is-expanded" id="allyworker-paste-content">
								<pre id="allyworker-paste-text"></pre>
							</div>
							<div class="allyworker-paste-actions">
								<button type="button" class="allyworker-show-more" id="allyworker-paste-expand"
									onclick="allyworkerToggleExpandPaste(this)"
									aria-expanded="true" aria-controls="allyworker-paste-content">
									<?php esc_html_e( 'Show less', 'allyworker' ); ?>
								</button>
								<button type="button" class="allyworker-btn allyworker-btn-primary" onclick="allyworkerCopyPaste(this)">
									<?php esc_html_e( 'Copy prompt', 'allyworker' ); ?>
								</button>
								<p id="allyworker-paste-warning"
									style="display:none; margin:0; font-size:13px; font-weight:600; color:var(--allyworker-brick);">
									<?php esc_html_e( "Don't share with anyone: it contains an application password that grants access to this WordPress site.", 'allyworker' ); ?>
								</p>
							</div>
						</div>

						<hr class="allyworker-hr">

						<!-- Server name -->
						<p style="margin:0 0 4px;">
							<button type="button" class="allyworker-link" id="allyworker-name-toggle"
								aria-expanded="false" aria-controls="allyworker-name-field"
								onclick="allyworkerToggleServerName(this)"
								style="background:none; border:none; cursor:pointer; padding:0; font-size:13px;">
								<?php esc_html_e( 'Change server name (optional)', 'allyworker' ); ?>
							</button>
						</p>
						<div id="allyworker-name-field" style="display:none; margin:6px 0 14px;">
							<div class="allyworker-field">
								<input type="text" id="allyworker-mcp-name"
									value="<?php echo esc_attr( $default_name ); ?>"
									placeholder="<?php echo esc_attr( $default_name ); ?>"
									maxlength="25"
									oninput="allyworkerUpdateName(this.value)">
								<div class="allyworker-hint">
									<?php
									// phpcs:disable Generic.Files.LineLength -- long translatable string
									esc_html_e( 'Editing here updates the connection text and JSON snippets below in real time. Each AI client config keeps its own name once saved on its side.', 'allyworker' );
									// phpcs:enable Generic.Files.LineLength
									?>
								</div>
							</div>
							<div id="allyworker-name-warning" class="allyworker-callout" style="display:none; margin-top:8px;">
								<span aria-hidden="true">⚠</span>
								<span><?php esc_html_e( 'Maximum 25 characters reached. Required for client compatibility.', 'allyworker' ); ?></span>
							</div>
							<div id="allyworker-name-suggestion" class="allyworker-callout" style="display:none; margin-top:8px;">
								<span aria-hidden="true">ⓘ</span>
								<span><?php esc_html_e( 'Tip: keep "allyworker" in the name so you (and your AI agent) can tell this MCP server apart from others.', 'allyworker' ); ?></span>
							</div>
						</div>

						<!-- JSON config for specific client -->
						<p style="margin:6px 0 4px;">
							<button type="button" class="allyworker-link" id="allyworker-manual-toggle"
								aria-expanded="false" aria-controls="allyworker-manual-config"
								onclick="allyworkerToggleManualConfig(this)"
								style="background:none; border:none; cursor:pointer; padding:0; font-size:13px;">
								<?php esc_html_e( 'Need the JSON config for a specific client?', 'allyworker' ); ?>
							</button>
						</p>
						<div id="allyworker-manual-config" style="display:none; margin-top:10px;">
							<p class="allyworker-hint" style="margin:0 0 4px;">
								<?php esc_html_e( 'Select your AI client to copy the JSON snippet for its config file.', 'allyworker' ); ?>
							</p>

							<div class="allyworker-callout" style="margin-bottom:0;">
								<span aria-hidden="true">ⓘ</span>
								<span>
									<strong><?php esc_html_e( 'Node.js 20.1 or higher is required.', 'allyworker' ); ?></strong>
									<?php esc_html_e( 'These configs use', 'allyworker' ); ?>
									<code class="allyworker-code">npx</code>
									<?php esc_html_e( 'to run the MCP transport. Run', 'allyworker' ); ?>
									<code class="allyworker-code">node -v</code>
									<?php esc_html_e( 'to check.', 'allyworker' ); ?>
									<?php
									printf(
										wp_kses(
											/* translators: %s: button label */
											__( "Can't install Node.js? Use the <strong>npx-free alternative</strong> below instead.", 'allyworker' ),
											[ 'strong' => [] ]
										)
									);
									?>
								</span>
							</div>

							<div class="allyworker-client-tabs" id="allyworker-manual-tabs">
								<?php
								$manual_clients = [
									'claude-code'    => 'Claude Code',
									'claude-desktop' => 'Claude Desktop',
									'codex'          => 'Codex',
									'antigravity'    => 'Antigravity',
									'cursor'         => 'Cursor',
									'vscode'         => 'VS Code',
									'github-copilot' => 'GitHub Copilot',
									'windsurf'       => 'Windsurf',
									'cline'          => 'Cline',
									'gemini-cli'     => 'Gemini CLI',
									'roo-code'       => 'Roo Code',
									'amazon-q'       => 'Amazon Q',
									'zed'            => 'Zed',
									'kilo-code'      => 'Kilo Code',
									'opencode'       => 'OpenCode',
								];
								$first          = true;
								foreach ( $manual_clients as $slug => $label ) :
									?>
									<button type="button"
										class="allyworker-client-tab<?php echo $first ? ' is-active' : ''; ?>"
										data-client="<?php echo esc_attr( $slug ); ?>">
										<?php echo esc_html( $label ); ?>
									</button>
									<?php $first = false; ?>
								<?php endforeach; ?>
							</div>

							<div class="allyworker-config-block">
								<pre id="allyworker-config-code"></pre>
								<button type="button" class="allyworker-copy-code-btn" onclick="allyworkerCopyConfig(this)">
									<?php esc_html_e( 'Copy', 'allyworker' ); ?>
								</button>
							</div>
							<div class="allyworker-config-footer">
								<div id="allyworker-config-hint" class="allyworker-config-hint allyworker-hint"></div>
								<div id="allyworker-config-paths" class="allyworker-config-paths" style="display:none;"></div>
							</div>
						</div>

						<!-- npx-free alternative -->
						<p style="margin:10px 0 4px;">
							<button type="button" class="allyworker-link" id="allyworker-npxless-toggle"
								aria-expanded="false" aria-controls="allyworker-npxless-config"
								onclick="allyworkerToggleNpxless(this)"
								style="background:none; border:none; cursor:pointer; padding:0; font-size:13px;">
								<?php esc_html_e( 'Configs above not working? Try this npx-free alternative.', 'allyworker' ); ?>
							</button>
						</p>
						<div id="allyworker-npxless-config" style="display:none; margin-top:10px;">
							<p class="allyworker-hint" style="margin:0 0 4px;">
								<?php esc_html_e( 'Copy this configuration snippet to connect using direct HTTP (no Node/npx required).', 'allyworker' ); ?>
							</p>
							<div class="allyworker-client-tabs">
								<button type="button"
									class="allyworker-client-tab allyworker-npxless-tab is-active"
									data-client="claude">
									<?php esc_html_e( 'Claude Code', 'allyworker' ); ?>
								</button>
								<button type="button"
									class="allyworker-client-tab allyworker-npxless-tab"
									data-client="codex">
									<?php esc_html_e( 'Codex', 'allyworker' ); ?>
								</button>
							</div>
							<div class="allyworker-config-block">
								<pre id="allyworker-npxless-code"></pre>
								<button type="button" class="allyworker-copy-code-btn" onclick="allyworkerCopyNpxless(this)">
									<?php esc_html_e( 'Copy', 'allyworker' ); ?>
								</button>
							</div>
							<div class="allyworker-config-footer">
								<div id="allyworker-npxless-hint" class="allyworker-config-hint allyworker-hint"></div>
								<div id="allyworker-npxless-paths" class="allyworker-config-paths"></div>
							</div>
						</div>
					</div>
				</div>

			</div><!-- .allyworker-spine -->

		</div><!-- #allyworker-configuration -->

		<?php
		// Pass server-side data to the external configuration.js module.
		// All logic lives in src/admin/components/configuration.js — no inline JS here.
		wp_add_inline_script(
			'allyworker-admin',
			'window.allyworkerConfig = ' . wp_json_encode(
				[
					'mcpUrl'        => $mcp_url,
					'username'      => $username,
					'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
					'ajaxNonce'     => wp_create_nonce( self::AJAX_GENERATE ),
					'revokeNonce'   => wp_create_nonce( self::AJAX_REVOKE ),
					'defaultName'   => $default_name,
					'pasteTemplate' => self::get_paste_template( $mcp_url, $username ),
					'ajaxGenerate'  => self::AJAX_GENERATE,
					'ajaxRevoke'    => self::AJAX_REVOKE,
					'step2Complete' => ! empty( $existing_passwords ),
					'l10n'          => [
						'copied'            => __( 'Copied!', 'allyworker' ),
						'showLess'          => __( 'Show less', 'allyworker' ),
						'showFull'          => __( 'Show full text', 'allyworker' ),
						'generateAnother'   => __( 'Generate another application password', 'allyworker' ),
						'never'             => __( 'Never', 'allyworker' ),
						'revoke'            => __( 'Revoke', 'allyworker' ),
						'revokeConfirm'     => __( 'Revoke this application password? The AI client using it will lose access immediately.', 'allyworker' ),
						'errorNameRequired' => __( 'Please enter a name for this password.', 'allyworker' ),
						'errorGenerate'     => __( 'Error generating password.', 'allyworker' ),
						'errorNetwork'      => __( 'Network error. Please try again.', 'allyworker' ),
						'completeStep1'     => __( 'Complete step 1 first', 'allyworker' ),
						'completeStep2'     => __( 'Complete step 2 first', 'allyworker' ),
					],
				]
			) . ';',
			'before'
		);
	}

	/**
	 * Handle ability enable/disable form submission.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private static function handle_toggle(): void {
		if ( ! isset( $_POST['allyworker_abilities_toggle'] ) ) {
			return;
		}
		check_admin_referer( 'allyworker_toggle_abilities', 'allyworker_toggle_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$value = sanitize_text_field( wp_unslash( $_POST['allyworker_abilities_value'] ?? '0' ) );

		// When enabling, the administrator must explicitly confirm they understand the risks.
		if ( '1' === $value ) {
			$confirmed = isset( $_POST['allyworker_confirm'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['allyworker_confirm'] ) );
			if ( ! $confirmed ) {
				return;
			}
		}

		update_option( AdminMenu::ABILITIES_ENABLED_OPTION, '1' === $value, false );
	}

	/**
	 * AJAX handler: generate a new Application Password for AllyWorker.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_generate_password(): void {
		check_ajax_referer( self::AJAX_GENERATE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'allyworker' ) );
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			wp_send_json_error( __( 'Application Passwords are not available.', 'allyworker' ) );
		}

		$raw_name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		// First password (no name provided) → stored as "AllyWorker".
		// Subsequent passwords → stored as "AllyWorker: {name}".
		if ( '' === $raw_name ) {
			$name = 'AllyWorker';
		} else {
			$name = 'AllyWorker: ' . $raw_name;
		}
		$user_id = get_current_user_id();

		$result = \WP_Application_Passwords::create_new_application_password( $user_id, [ 'name' => $name ] );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		// $result[0] = plain-text password, $result[1] = array of app password data.
		$plain    = $result[0];
		$app_data = $result[1];

		wp_send_json_success(
			[
				'password' => \WP_Application_Passwords::chunk_password( $plain ),
				'uuid'     => $app_data['uuid'],
				'name'     => $app_data['name'],
				'created'  => wp_date( get_option( 'date_format' ) . ' g:i a', $app_data['created'] ),
			]
		);
	}

	/**
	 * AJAX handler: revoke an existing AllyWorker Application Password.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_revoke_password(): void {
		check_ajax_referer( self::AJAX_REVOKE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'allyworker' ) );
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			wp_send_json_error( __( 'Application Passwords are not available.', 'allyworker' ) );
		}

		$uuid    = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';
		$user_id = get_current_user_id();
		$result  = \WP_Application_Passwords::delete_application_password( $user_id, $uuid );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		wp_send_json_success();
	}

	// Helpers.
	/**
	 * Get the list of AllyWorker Application Passwords for the current user.
	 *
	 * @since 1.0.0
	 * @return array<int, array<string, string>>
	 */
	private static function get_existing_passwords( int $user_id ): array {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return [];
		}

		$all = \WP_Application_Passwords::get_user_application_passwords( $user_id );
		if ( ! is_array( $all ) ) {
			return [];
		}

		$result = [];
		foreach ( $all as $pw ) {
			$pw_name = (string) ( $pw['name'] ?? '' );

			// Only show passwords created by AllyWorker: exact "AllyWorker" or "AllyWorker: *".
			if ( 'AllyWorker' !== $pw_name && 0 !== stripos( $pw_name, 'AllyWorker: ' ) ) {
				continue;
			}

			$result[] = [
				'uuid'         => (string) ( $pw['uuid'] ?? '' ),
				'name'         => $pw_name,
				// Show the full stored name (prefix visible in the table).
				'display_name' => $pw_name,
				'created'      => $pw['created'] ? (string) wp_date( get_option( 'date_format' ) . ' g:i a', $pw['created'] ) : '—',
				'last_used'    => $pw['last_used'] ? (string) wp_date( get_option( 'date_format' ), $pw['last_used'] ) : __( 'Never', 'allyworker' ),
			];
		}

		return $result;
	}

	/**
	 * Check whether Application Passwords feature is available on this site.
	 *
	 * @since 1.0.0
	 * @return bool True if Application Passwords can be used.
	 */
	private static function application_passwords_available(): bool {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return false;
		}
		return is_ssl() || in_array( wp_get_environment_type(), [ 'local', 'development' ], true );
	}

	/**
	 * Build the connect-your-AI-client paste template string.
	 *
	 * @since 1.0.0
	 * @return string Markdown-like instructions for configuring the MCP client.
	 */
	private static function get_paste_template( string $mcp_url = '', string $username = '' ): string {
		return "I want to add this WordPress site as an MCP server to this AI client.\n\n"
			. "Connection details:\n"
			. '- Server URL: ' . $mcp_url . "\n"
			. '- Username: ' . $username . "\n"
			. "- Application password: __ALLYWORKER_PW_SLOT__\n"
			. "- Server name to use in the config: __ALLYWORKER_MCP_NAME__\n"
			. "- Transport: @automattic/mcp-wordpress-remote via npx\n\n"
			. "Setup rules:\n"
			// phpcs:disable Generic.Files.LineLength -- long instructional strings for AI client config
			. "- Pass credentials ONLY as env vars: WP_API_URL, WP_API_USERNAME, WP_API_PASSWORD. Do NOT use CLI flags like --url or --password (the package ignores them).\n"
			. "- args array must be exactly [\"-y\", \"@automattic/mcp-wordpress-remote@latest\"].\n\n"
			. "Don't ask me to confirm choices already specified above. After writing the config, restart or reload the MCP session (most clients require it), then verify by listing the server's tools. If it fails, show me the stderr from the npx process before proposing changes.\n\n"
			. 'If you cannot modify the config of this AI client from here, tell me to expand "Need the JSON config for a specific client?" on the AllyWorker Configuration page and copy the snippet manually.';
			// phpcs:enable Generic.Files.LineLength
	}
}
