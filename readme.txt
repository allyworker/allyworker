=== AllyWorker ===
Contributors: theaminuldev
Tags: ai, mcp, artificial-intelligence, developer-tools, automation
Requires at least: 6.9
Tested up to: 7.1
Stable tag: 0.7.2
Requires PHP: 8.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

An MCP server for WordPress. Lets site administrators connect AI clients (Claude, Cursor, Copilot, etc.) to their own site over HTTPS using WordPress Application Passwords.

== Description ==

AllyWorker is a WordPress MCP (Model Context Protocol) server. It registers a set of strictly-defined "abilities" that authenticated AI clients can call over HTTPS. There is no arbitrary script injection — every operation is a named, typed ability with a fixed input schema, checked against the WordPress capability system before execution.

AllyWorker is **not** a code-insertion or script-injection plugin. It does not allow users to paste arbitrary code into a text box and have it run. The free plugin provides no PHP code execution at all; that capability is intentionally separated into [AllyWorker Pro](https://allyworker.com/pro/), which is a separate product aimed at development and staging environments.

**Who this plugin is for:** WordPress site administrators who use AI coding clients and want those clients to be able to read site state, manage content, and assist with development tasks — with the same authentication security model WordPress already uses for Application Passwords.

= What AI agents can do with AllyWorker (free) =

* **Read files** — inspect theme files, plugin code, and configuration (read-only; no writes to arbitrary paths)
* **List directories** to understand the file structure of the installation
* **Get a full site snapshot** — WP version, PHP version, active plugins, active theme, site URLs
* **Query posts** using standard `WP_Query` arguments
* **Read WordPress options** via the Options API
* **Set WordPress options** — update site settings through the native options API
* **Upload non-PHP, non-script files** via a temporary signed-token endpoint (PHP, server-configuration files, JavaScript, and CSS are blocked unconditionally; the block is enforced at both token-issuance and upload time so a hand-crafted token cannot bypass it)
* **Manage sandbox PHP snippets** — enable or disable files in the sandbox directory via the admin UI (PHP file execution in the sandbox requires AllyWorker Pro; the free plugin manages the list but does not load the files itself)
* **Create a temporary admin session link** for browser automation tools (e.g. Claude in Chrome)
* **Write Gutenberg block content** to any post, page, or template through a browser-based finalizer queue
* **Create and manage Skills** — Markdown playbooks stored in the database that give agents standing instructions about your site

= AI Skills system =

Skills are short Markdown playbooks stored in WordPress. They capture site-specific conventions, template IDs, naming rules, and multi-step workflows. The agent reads only each skill's description at session start and loads the full body on demand. Skills can be:

* Created and edited from **AllyWorker → Skills** in the admin
* Created by the agent after completing a complex task (so it remembers next time)
* Restored to any prior version using built-in revision history
* Shared across all AI clients connected to the same site

= Gutenberg Block Editor Queue =

Writing Gutenberg blocks requires the JavaScript block registry running in a real browser. AllyWorker solves this with a queue-and-finalize flow:

1. The agent queues block changes via the `allyworker/gutenberg-write-content` ability
2. You open the **Block Editor Queue** page in WordPress admin
3. Changes are applied automatically using the live block registry
4. The agent receives confirmation once finalization is complete

This works for any block — core blocks, theme blocks, ACF blocks, custom blocks.

= Security architecture =

AllyWorker is built around the following controls. Each one is active in the free plugin with no configuration required.

**Authentication — WordPress Application Passwords only.** Every ability request must include a valid WordPress Application Password. No custom token system; no separate credential store. Application Passwords are native to WordPress, scoped to a single user, and revocable individually from the WordPress admin at any time.

**Capability check on every request.** Every ability — not just the toggle — verifies that the authenticated user has the `manage_options` capability before executing (or `super_admin` on Multisite). An Application Password belonging to a subscriber or editor cannot call any AllyWorker ability.

**HTTPS required.** WordPress Application Passwords require HTTPS. AllyWorker enforces this: the Application Password UI in Step 2 is blocked unless the site is running over SSL, or `WP_ENVIRONMENT_TYPE` is set to `local` or `development`. Credentials are never transmitted in clear text.

**Explicit administrator confirmation before enabling.** The enable-abilities toggle requires a checkbox confirmation that the administrator has read and understood what the plugin does. The server-side handler verifies the checkbox was submitted; the toggle cannot be activated by a CSRF or a pre-filled form.

**DISALLOW_FILE_MODS respected.** When WordPress's `DISALLOW_FILE_MODS` constant is defined and `true` — the signal managed hosts use to lock down file editing — AllyWorker blocks all sandbox file-enable operations and PHP file uploads. This ensures AllyWorker integrates correctly with the WordPress security model used by managed hosting providers.

**No PHP upload, script upload, or arbitrary code execution in the free plugin.** The free plugin contains no `eval()`, no `create_function()`, and no mechanism to execute arbitrary PHP, JavaScript, or CSS submitted by an agent or user. PHP and server-configuration files are blocked unconditionally. JavaScript and CSS files (`.js`, `.mjs`, `.css`, `.scss`, etc.) are also blocked — uploading these to ABSPATH could overwrite active theme or plugin assets, constituting browser-script injection. Both blocks are enforced at token-issuance (`CreateUploadLink`) and again at upload time (`UploadEndpoint`), so a hand-crafted token cannot bypass either guard. The `allyworker/php-execute` ability, sandbox PHP execution, and JS/CSS upload (`allyworker/script-upload-link`) exist only in AllyWorker Pro, intended for development and staging environments.

**Sandbox directory is managed, not executed, in the free plugin.** The sandbox directory (inside your WordPress uploads folder at `wp-content/uploads/allyworker-sandbox/`) is a location where a site administrator can place PHP snippets for use with AllyWorker Pro. The free plugin provides the admin UI to enable or disable individual files, but it does not load or execute any of those files itself. PHP execution from the sandbox requires AllyWorker Pro, which hooks into the sandbox loading action. Enabling a sandbox file is blocked when `DISALLOW_FILE_MODS` is true.

**Per-ability granular control.** Every individual ability can be disabled from **AllyWorker → Ability Settings** without deactivating the plugin. An administrator can, for example, allow file reads but block option writes, or disable the upload link entirely.

**No external data transmission.** AllyWorker makes no outgoing HTTP requests. There is no telemetry, no external API, and no hosted service. All communication is between the administrator's AI client and their own WordPress server.

= Supported AI clients =

Claude Code, Claude Desktop, Cursor, VS Code, GitHub Copilot, Windsurf, Cline, Codex, Gemini CLI, Roo Code, Amazon Q, Zed, Kilo Code, OpenCode, Antigravity, and any client that supports MCP over HTTP with `@automattic/mcp-wordpress-remote`.

= Requirements =

* WordPress 6.9 or later (uses the WordPress Abilities API introduced in 6.9)
* PHP 8.0 or later
* HTTPS enabled on your server (or `WP_ENVIRONMENT_TYPE` set to `local` or `development` for local dev)

== Installation ==

= Automatic installation =

1. Go to **Plugins → Add New** in your WordPress admin.
2. Search for **AllyWorker**.
3. Click **Install Now**, then **Activate**.

= Manual installation =

1. Download the plugin zip from WordPress.org.
2. Go to **Plugins → Add New → Upload Plugin**.
3. Upload the zip and click **Install Now**, then **Activate**.

= First-time setup =

After activating the plugin, go to **AllyWorker → Configuration** and follow the three steps:

1. **Enable AI Abilities** — click the toggle to start the MCP server.
2. **Create an Application Password** — click **Generate application password**. The password is embedded into the connection text automatically.
3. **Connect your AI client** — copy the connection prompt and paste it into your AI agent. The agent writes the correct config for your client.

See the full [Get Started guide](https://allyworker.com/docs-getting-started.html) for detailed instructions per client.

== Frequently Asked Questions ==

= Is AllyWorker a script insertion or code execution plugin? =

No. AllyWorker free does not allow arbitrary code execution or script insertion of any kind. There is no text box for pasting PHP, no `eval()`, and no mechanism to run code submitted by an agent. Every operation is a named, typed, schema-validated ability that runs through the WordPress capability system.

The **sandbox** is a designated directory for PHP snippets. An agent can enable or disable files already in that directory via the admin UI, but only when the administrator has `manage_options` capability and `DISALLOW_FILE_MODS` is not set. PHP file uploads are blocked unconditionally in the free plugin — the sandbox directory does not receive PHP files from agents. Execution of sandbox files requires AllyWorker Pro.

PHP code execution (`allyworker/php-execute`), sandbox PHP loading, and WP-CLI (`allyworker/wpcli-run`) are Pro-only capabilities in [AllyWorker Pro](https://allyworker.com/pro/), a separate plugin intended for development and staging environments.

= What is the difference between AllyWorker free and AllyWorker Pro? =

The free plugin gives agents read-only and structured-write access: reading files and site state, querying posts, managing options, uploading non-PHP files, writing Gutenberg blocks, managing sandbox snippets, and managing Skills. There is no arbitrary code execution in the free plugin.

[AllyWorker Pro](https://allyworker.com/pro/) adds development-environment abilities: arbitrary PHP execution, WP-CLI, direct SQL, and full filesystem write/edit/delete access. Pro is a separate plugin intended for development and staging environments where those capabilities are needed and the administrator understands the risk model.

= Is AllyWorker safe to use on a production site? =

The free plugin contains no arbitrary code execution, so the risk profile is significantly lower than Pro. Any plugin that lets an authenticated agent set WordPress options or upload files should be used with awareness. Recommended practices: revoke Application Passwords for any AI client you no longer use; review **AllyWorker → Ability Settings** to disable individual abilities you do not need; never share an Application Password with anyone else. On managed hosts where `DISALLOW_FILE_MODS` is set, sandbox file operations are automatically blocked.

= Does this work on shared hosting? =

Yes. The free plugin has no dependency on `proc_open()` or WP-CLI. All free abilities work on standard shared hosting with HTTPS enabled. (WP-CLI execution is a Pro-only ability that requires `proc_open()`.)

= How do I revoke an agent's access? =

Go to **AllyWorker → Configuration**, scroll to the password table in Step 2, and click **Revoke** next to the password you want to remove. You can also revoke from **Users → Profile → Application Passwords**.

= Can I restrict which tools the agent can use? =

Yes. Go to **AllyWorker → Ability Settings** to enable or disable individual abilities. For example, you can allow file reads but block option writes, or disable the upload link ability entirely.

= Does this work with Claude Code specifically? =

Yes. Claude Code is the primary supported client. The connection prompt generated in Step 3 is optimised for Claude Code. You can also use the JSON config tab for the exact `claude mcp add` snippet.

= What is a Skill? =

A Skill is a Markdown document stored in your WordPress database. It gives the AI agent standing instructions specific to your site — things like which template IDs to use, your naming conventions, or multi-step workflows. The agent reads the skill catalog at session start and loads individual skills when their description matches the current task.

= Does AllyWorker send data to any external service? =

No. AllyWorker only communicates between your server and the AI client connecting to it. There is no telemetry, no external API calls, and no hosted service.

= Where is the sandbox directory? =

The sandbox directory is `wp-content/uploads/allyworker-sandbox/` (inside your WordPress uploads folder). The free plugin provides an admin UI to enable or disable individual files in that directory, but does not execute any of them itself. PHP execution from the sandbox requires AllyWorker Pro, which loads enabled files on each WordPress request and auto-disables files that cause a fatal error. PHP uploads via `create-upload-link` are not permitted in the free plugin.

= How does Gutenberg content writing work? =

Because Gutenberg block serialization requires the JavaScript block registry in a real browser, content changes are queued and applied through the **Block Editor Queue** page in the WordPress admin. The agent queues a change, you open the queue page, and the change is applied automatically. This supports all registered blocks including third-party and ACF blocks.

= Does this work on WordPress Multisite? =

Yes. On multisite, only super admins can access AllyWorker settings and call abilities. Individual site administrators do not have access.

= I get "HTTPS required" in Step 2. What do I do? =

WordPress Application Passwords require HTTPS. For local development, add this to `wp-config.php`:

`define( 'WP_ENVIRONMENT_TYPE', 'local' );`

For staging or production, enable an SSL certificate (Let's Encrypt is free on most hosts).

== Screenshots ==

1. Configuration page — three-step setup: enable abilities, generate an application password, connect your AI client
2. Skills admin — create, edit, and manage AI playbooks with revision history
3. Ability Settings — enable or disable individual abilities, including Pro abilities when AllyWorker Pro is active
4. Block Editor Queue — review and finalize Gutenberg content changes queued by the agent
5. The admin bar "AllyWorker ON" indicator — a persistent reminder that AI abilities are active

== Source Code ==

The full source code is publicly available on GitHub:
https://github.com/allyworker/allyworker

The unminified source files are also included in this plugin package inside the `src/` directory:

* JavaScript: `src/admin/index.js` and `src/admin/components/`
* CSS/SCSS: `src/scss/admin.scss` and `src/scss/partials/`

Build tool: `@wordpress/scripts` (webpack-based). To regenerate the compiled assets:

1. Install Node.js dependencies: `npm install`
2. Build: `npm run build`

The compiled files are `assets/admin/admin.js` and `assets/admin/admin.css`.

== Changelog ==

= 0.7.2 – 2026-09-13 =
**Security**
* Blocked JS/CSS uploads in `create-upload-link` at both ability and endpoint level; stale tokens cannot bypass the guard. Pro gets `script-upload-link` for dev/staging.
* `option-set` now has the same credential denylist as `option-get`, plus protection for critical core options (`siteurl`, `active_plugins`, `template`, auth keys, etc.).
* `FileManager::resolve_path()` now walks ancestor directories through `realpath()` for non-existent paths, closing a symlink traversal gap.

**Fixed**
* `UploadEndpoint::copy_limited_stream()` — partial `fwrite()` (integer < chunk size) now treated as an error instead of silent success.

= 0.7.1 – 2026-08-30 =
**Security**
* `create-admin-access-link` now always logs in as the calling user; it can no longer be used to mint an admin browser session for a *different* administrator, which would have bypassed that administrator's own credentials/2FA. `AdminAccessEndpoint::create_token()` no longer accepts a caller-supplied `user_id` at all — it derives the target from the authenticated session, so no future or alternate caller can reintroduce the bypass.
* `option-get` now refuses to read options whose name looks like it holds a credential (API key, secret, password, or token — e.g. `connectors_ai_*_api_key`), so the ability can't be used to exfiltrate secrets belonging to WordPress core or other plugins.
* Uploads via `create-upload-link` now block a full set of server-executable extensions (`.phtml`, `.phar`, `.cgi`, `.asp`/`.aspx`, `.jsp`, `.sh`, etc.), not just a literal `.php`, matching common host handler configurations.
* `discover-abilities` no longer advertises Pro-only capabilities (PHP execution, WP-CLI, file write/edit/delete) in its instructions text unless the corresponding ability is actually registered.

= 0.7.0 – 2026-08-26 =
**Security**
* Fixed path traversal in `FileManager::resolve_path()` — canonicalize `..` segments before prefix check.
* Fixed path traversal in `UploadEndpoint::resolve_path()` — same class of issue; `..` now resolved before `str_starts_with` ABSPATH check.
* Raised `DiscoverAbilities` permission from `read` to `manage_options`.
* Blocked direct HTTP access to `stubs/wordpress-constants.php`.

**Fixed**
* Replaced inline `<script>` redirect in `AdminMenu` with `wp_safe_redirect() + exit`.
* Replaced `admin_head` inline CSS in `AdminMenu` with `wp_add_inline_style()` via `admin_enqueue_scripts`.
* Removed plugin-written `.htaccess` from sandbox directory creation.
* Moved sandbox directory from `wp-content/` to `wp-content/uploads/allyworker-sandbox/`.
* Fixed `readme.txt`: plugin name, `Tested up to`, contributors, added Source Code section.
* Removed non-existent `Domain Path: /languages` from plugin header.

**Removed**
* `PhpRunner`, `CliRunner`, and `DbRunner` class bodies fully removed from the free plugin. Implementations live exclusively in AllyWorker Pro.

= 0.6.0 (beta) – 2026-06-20 =
**Removed**
* Remove PHP execution, WP-CLI runner, direct database queries, and filesystem write/edit/delete from AllyWorker. The free plugin now focuses on read, inspect, structured-write, Skills, Gutenberg, and sandbox management.

**Added**
* Pro ability section on the Ability Settings page — shows what AllyWorker Pro unlocks and displays a Pro badge when Pro is not active.

= 0.5.0 (beta) – 2026-04-23 =
**Added**
* Core site abilities: read site info, query posts, read and write WordPress options, execute PHP code, and run WP-CLI commands.
* File system abilities: read files, list directories, write, edit, or delete files, enable or disable sandbox snippets, and generate a temporary upload link.
* Skills abilities: create, read, update, and delete Skills; list revision history and restore any prior version.
* Gutenberg abilities: read block content, queue and write Gutenberg block changes, and manage the full finalization batch lifecycle.

= 0.4.0 (beta) – 2026-04-05 =
**Added**
* Skills admin page with full revision history and one-click restore.
* Sandbox directory (`wp-content/allyworker-sandbox/`) with crash recovery — PHP files that cause a fatal error are automatically disabled.
* Block Editor Queue with real-time SSE progress and a polling fallback for environments that do not support SSE.
* Ability Settings page — enable or disable any individual ability without disabling the whole plugin.
* Configuration page — guided three-step setup with per-client JSON config snippets for every supported AI client.
* Admin bar indicator ("AllyWorker ON") so you always know when AI abilities are live.
* Multisite support — only super admins can access AllyWorker settings and call abilities.
* Automatic multilingual plugin detection: the agent's environment instructions note when WPML, Polylang, or TranslatePress is active.

= 0.3.0 (beta) – 2026-03-15 =
* Initial release of AllyWorker free — read files, inspect site state, manage options, query posts, write Gutenberg content, and build agent Skills.