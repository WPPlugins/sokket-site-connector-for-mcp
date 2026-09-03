=== Sokket – MCP Server: Site Connector for Claude, ChatGPT, Cursor & Any AI Agent ===
Contributors: beautifulplugins
Tags: mcp, mcp server, ai agent, claude, chatgpt
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your site into a self-hosted MCP server so AI clients like Claude, ChatGPT, and Cursor can inspect and manage it with permissions you control.

== Description ==

Sokket – Site Connector for MCP exposes your WordPress site as a lightweight, self-hosted **MCP (Model Context Protocol) server**. Any MCP-compatible AI client — Claude Code, Claude Desktop, ChatGPT, Cursor, VS Code, Windsurf, and others — can connect to your site and work with it using a tool set and permission level that you, the admin, control.

The primary use case is a developer or site owner pointing an AI agent at their own site to **audit it, debug it, and fix issues**: check versions and environment, list plugins and themes, read the tail of the PHP error log, search and inspect content, and (only when explicitly enabled) create or update posts.

= Your site stays under your control =

* **100% self-hosted.** The MCP server runs inside your WordPress install. There is no SaaS component and no account to create.
* **No external service calls.** This plugin makes **no outbound requests to any AI provider or any other external service**. It never sends your data anywhere. It only *receives* inbound connections from the AI clients you configure, on an endpoint you can switch off at any time.
* **No AI API keys.** The plugin is provider-agnostic and stores no AI credentials. Your AI client authenticates to *your site* with a token you create.

= Security model =

* The server is **disabled by default** after activation.
* Access requires a **bearer token** created in the admin. Tokens are stored only as SHA-256 hashes; the plaintext is shown exactly once. WordPress Application Passwords are also accepted.
* Every token is **bound to a WordPress user** — a request can never do anything that user could not do. Every tool call passes a real capability check.
* Per-token **tool allowlist** and a **read-only ceiling**: write tools are off by default and must be enabled explicitly per token.
* Rate limiting, origin validation, timing-safe token comparison, and a capped **audit log** of recent tool calls.

= Included tools (v1.0) =

* `get_site_info` — WordPress/PHP/DB versions, active theme, environment, debug flags
* `list_plugins` — installed plugins, versions, update availability
* `list_themes` — installed themes
* `get_php_error_log_tail` — last lines of the server-configured PHP error log (admins only)
* `list_posts`, `get_post`, `search_content` — content inspection
* `create_post`, `update_post` — content writes (off by default, per token)

Developers can register additional tools via the `sokket_register_tools` filter.

== Frequently Asked Questions ==

= Does this plugin send my content to an AI company? =

No. The plugin makes no outbound requests to AI providers or any other external service. AI clients that *you* configure connect *to your site*, authenticate with a token you created, and can only use the tools that token allows.

= Which AI clients work with it? =

Any MCP-compatible client that supports remote servers over Streamable HTTP, including Claude Code, Claude Desktop, ChatGPT, Cursor, VS Code, and Windsurf. The "Connect your AI client" tab generates the exact command or configuration for your site.

= Is it safe to install on a production site? =

The server is disabled by default and rejects every request until you enable it. When enabled, access requires a token bound to a WordPress user, and each tool call is checked against that user's capabilities plus the token's own allowlist. You can revoke any token instantly.

= Can the AI modify files or run database queries? =

No. Version 1.0 deliberately ships no filesystem write, database query, or command execution tools. The only write tools are `create_post` and `update_post`, both off by default.

= Does it work with the WordPress REST API disabled? =

No. The MCP endpoint is a REST route (`/wp-json/sokket/v1/mcp`), so the REST API must be reachable.

== Screenshots ==

1. Dashboard — shows the server status, endpoint, and recent activity.
2. Settings — General tab
3. Settings — Access tab
4. Connections — OAuth tab
5. Connections — Connect your AI client tab

== Changelog ==

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.0 =
Initial release.
