# Abilities Reference

Abilities are the tools AllyWorker exposes to AI agents via the MCP server. Every ability requires the agent to be authenticated with an Application Password and AI Abilities to be enabled on the **Configuration** page.

All ability names follow the pattern `allyworker/<name>`.

---

## Session start

### `allyworker/discover-abilities`

Returns the full list of registered MCP tools plus a rich instruction block: WordPress/PHP version, locale, installed plugins (active/inactive), WordPress-native development guidelines, active theme, and the skill catalog.

**Call this first at the start of every agent session.** Agents that skip this step will not see environment context or available skills.

---

## Site abilities

### `allyworker/php-execute`

Run arbitrary PHP code inside the live WordPress process.

| Input | Type | Description |
|---|---|---|
| `code` | string | PHP to execute. **Do not include the opening `<?php` tag.** |

The full WordPress environment is available: `$wpdb`, all functions, all active plugins. Output is captured and returned.

**Example use:** Query the database, call a plugin's API, inspect option values, run one-off data migrations.

> Always inspect before modifying. Read first, then write.

---

### `allyworker/wpcli-run`

Execute a WP-CLI command.

| Input | Type | Description |
|---|---|---|
| `command` | string | The WP-CLI command **without** the leading `wp`. |
| `timeout` | integer (optional) | Timeout in seconds. |

**Examples:**
- `plugin list` — list installed plugins
- `post list --post_type=page --format=json` — list pages as JSON
- `cache flush` — flush the object cache

---

### `allyworker/db-query`

Run a SQL query via `$wpdb`.

| Input | Type | Description |
|---|---|---|
| `sql` | string | SQL query. Use `%s`/`%d` placeholders for parameterised values. |
| `args` | array (optional) | Values for placeholders. |

SELECT returns rows. INSERT / UPDATE / DELETE returns affected row count.

---

### `allyworker/site-info`

Returns a full install snapshot: WP version, PHP version, active plugins, active theme, site URL, and admin URL. No arguments.

---

### `allyworker/option-get` / `allyworker/option-set`

Get or set a WordPress option.

| Input | Type | Description |
|---|---|---|
| `option_name` | string | The option key. |
| `option_value` | mixed | (set only) The value to store. |
| `autoload` | boolean (optional) | Whether to autoload. |

`option-get` refuses to read an option whose name looks like it holds a credential (contains `api_key`, `secret`, `password`, `token`, etc.) — this prevents the ability from being used to read API keys or secrets belonging to WordPress core or other plugins.

---

### `allyworker/post-query`

Run a `WP_Query`.

| Input | Type | Description |
|---|---|---|
| `query_args` | object | Standard `WP_Query` arguments. |

Returns `found_posts` count and a `posts` array.

---

### `allyworker/create-admin-access-link`

Generates a one-time admin login link for the currently authenticated user. It cannot be used to log in as a different administrator.

| Input | Type | Description |
|---|---|---|
| `expires_in` | integer (optional) | Seconds before the access token expires (30–600). Default 300. |
| `session_expires_in` | integer (optional) | WordPress session lifetime in seconds after login (60–3600). Default 1800. |
| `admin_path` | string (optional) | Admin path to redirect to after login, relative to `wp-admin/`. |

The link expires after one use. Useful when the agent needs a browser session for tasks it cannot perform via the API.

---

## File abilities

All file paths must be absolute. Writes create a `.bak` backup of the previous file before overwriting.

### `allyworker/file-read`

Read a file and return its contents.

| Input | Type |
|---|---|
| `path` | Absolute path to the file. |

---

### `allyworker/file-write`

Write (or create) a file atomically.

| Input | Type |
|---|---|
| `path` | Absolute path. |
| `content` | String content to write. |

---

### `allyworker/file-edit`

Apply a targeted search-and-replace to an existing file.

| Input | Type | Description |
|---|---|---|
| `path` | string | Absolute path. |
| `old_string` | string | Exact text to find. |
| `new_string` | string | Replacement text. |

---

### `allyworker/file-list`

List a directory.

| Input | Type | Description |
|---|---|---|
| `path` | string | Directory to list. |
| `recursive` | boolean (optional) | Whether to list recursively. |

---

### `allyworker/file-delete`

Delete a file.

| Input | Type |
|---|---|
| `path` | Absolute path to the file. |

---

### `allyworker/file-disable` / `allyworker/file-enable`

Rename a sandbox PHP file to add or remove the `.disabled` extension, preventing or allowing it from being loaded. See the [Sandbox guide](./03-sandbox.md).

---

### `allyworker/create-upload-link`

Generate a signed URL the agent can use to upload a file directly to `wp-content/uploads/`.

---

## Skills abilities

See the [Skills guide](./02-skills.md) for the full workflow. Short reference:

| Ability | Description |
|---|---|
| `allyworker/skill-list` | List all skills (name, description, flags). |
| `allyworker/skill-read` | Read the full body of a skill by name. |
| `allyworker/skill-create` | Create a new skill. |
| `allyworker/skill-update` | Update an existing skill. |
| `allyworker/skill-delete` | Delete a skill. |
| `allyworker/skill-list-revisions` | List revision history for a skill. |
| `allyworker/skill-restore-revision` | Restore a skill to an earlier revision. |

---

## Gutenberg abilities

See the [Gutenberg guide](./04-gutenberg.md) for the full workflow. Short reference:

| Ability | Description |
|---|---|
| `allyworker/gutenberg-get-content` | Read the block content of a post/page. |
| `allyworker/gutenberg-write-content` | Queue a full content replacement (convenience wrapper). |
| `allyworker/gutenberg-create-pending-batch` | Create a new batch for multi-post changes. |
| `allyworker/gutenberg-add-pending-change` | Add one post's block change to an open batch. |
| `allyworker/gutenberg-enable-batch-finalization` | Mark batch as ready for the browser finalizer. |
| `allyworker/gutenberg-get-finalization-url` | Get the URL the user should open to finalize. |
| `allyworker/gutenberg-get-finalizer-runtime` | Poll finalization status (online, progress). |
