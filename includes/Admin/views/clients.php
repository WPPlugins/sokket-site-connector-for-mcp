<?php
/**
 * Connect-your-AI-client tab: setup instruction generator.
 *
 * The plugin never talks to any AI vendor. These are copy-paste
 * instructions for pointing an MCP client at this site.
 *
 * @package SOKKET
 *
 * @var string $endpoint_url MCP endpoint URL.
 */

defined( 'ABSPATH' ) || exit;

$sokket_endpoint = esc_url_raw( $endpoint_url );

$sokket_clients = array(
	'claude-code'          => array(
		'label'  => __( 'Claude Code', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Run this command in your terminal, replacing YOUR_TOKEN with a token from the Access tab:', 'sokket-site-connector-for-mcp' ),
		'config' => 'claude mcp add --transport http sokket-site-connector-for-mcp ' . $sokket_endpoint . ' --header "Authorization: Bearer YOUR_TOKEN"',
	),
	'claude-desktop'       => array(
		'label'  => __( 'Claude Desktop', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Settings → Connectors → Add custom connector, then paste this URL. Leave Client ID and Client Secret blank — the connector configures itself and asks you to sign in and approve. This requires OAuth to be enabled on the General tab.', 'sokket-site-connector-for-mcp' ),
		'config' => $sokket_endpoint,
	),

	'claude-desktop-token' => array(
		'label'  => __( 'Claude Desktop (bearer token)', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Use this instead if you would rather not enable OAuth. It proxies through mcp-remote and needs Node.js. On Windows the cmd wrapper and the environment variable are both required — Claude Desktop strips spaces inside args. Add it to claude_desktop_config.json:', 'sokket-site-connector-for-mcp' ),
		'config' => "{\n  \"mcpServers\": {\n    \"sokket-site-connector-for-mcp\": {\n      \"command\": \"cmd\",\n      \"args\": [\n        \"/c\",\n        \"npx\",\n        \"-y\",\n        \"mcp-remote\",\n        \"" . $sokket_endpoint . "\",\n        \"--header\",\n        \"Authorization:\${AUTH_HEADER}\"\n      ],\n      \"env\": {\n        \"AUTH_HEADER\": \"Bearer YOUR_TOKEN\"\n      }\n    }\n  }\n}",
	),
	'chatgpt'              => array(
		'label'  => __( 'ChatGPT', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'In ChatGPT: Settings → Connectors → Create (developer mode). Paste the endpoint URL below, choose "Bearer" authentication, and enter a token from the Access tab:', 'sokket-site-connector-for-mcp' ),
		'config' => $sokket_endpoint,
	),
	'cursor'               => array(
		'label'  => __( 'Cursor', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Add this to .cursor/mcp.json (project) or ~/.cursor/mcp.json (global):', 'sokket-site-connector-for-mcp' ),
		'config' => "{\n  \"mcpServers\": {\n    \"sokket-site-connector-for-mcp\": {\n      \"url\": \"" . $sokket_endpoint . "\",\n      \"headers\": {\n        \"Authorization\": \"Bearer YOUR_TOKEN\"\n      }\n    }\n  }\n}",
	),
	'vscode'               => array(
		'label'  => __( 'VS Code', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Add this to .vscode/mcp.json in your workspace:', 'sokket-site-connector-for-mcp' ),
		'config' => "{\n  \"servers\": {\n    \"sokket-site-connector-for-mcp\": {\n      \"type\": \"http\",\n      \"url\": \"" . $sokket_endpoint . "\",\n      \"headers\": {\n        \"Authorization\": \"Bearer YOUR_TOKEN\"\n      }\n    }\n  }\n}",
	),
	'windsurf'             => array(
		'label'  => __( 'Windsurf', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Add this to ~/.codeium/windsurf/mcp_config.json:', 'sokket-site-connector-for-mcp' ),
		'config' => "{\n  \"mcpServers\": {\n    \"sokket-site-connector-for-mcp\": {\n      \"serverUrl\": \"" . $sokket_endpoint . "\",\n      \"headers\": {\n        \"Authorization\": \"Bearer YOUR_TOKEN\"\n      }\n    }\n  }\n}",
	),
	'generic'              => array(
		'label'  => __( 'Other (generic MCP client)', 'sokket-site-connector-for-mcp' ),
		'intro'  => __( 'Use these connection details in any MCP-compatible client:', 'sokket-site-connector-for-mcp' ),
		'config' => 'Endpoint:  ' . $sokket_endpoint . "\nTransport: Streamable HTTP (JSON-RPC 2.0 over POST)\nAuth:      Authorization: Bearer YOUR_TOKEN",
	),
);
?>
<div class="sokket-section">
	<h2><?php esc_html_e( 'Connect your AI client', 'sokket-site-connector-for-mcp' ); ?></h2>

	<p>
		<?php esc_html_e( 'Every client connects to the same endpoint — only the setup steps differ. Create a token on the Access tab first.', 'sokket-site-connector-for-mcp' ); ?>
	</p>

	<p>
		<label for="sokket-client-select"><strong><?php esc_html_e( 'Your client:', 'sokket-site-connector-for-mcp' ); ?></strong></label>
		<select id="sokket-client-select">
			<?php foreach ( $sokket_clients as $sokket_key => $sokket_client ) : ?>
				<option value="<?php echo esc_attr( $sokket_key ); ?>"><?php echo esc_html( $sokket_client['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>

	<?php $sokket_first = true; ?>
	<?php foreach ( $sokket_clients as $sokket_key => $sokket_client ) : ?>
		<div class="sokket-client-config" data-client="<?php echo esc_attr( $sokket_key ); ?>" <?php echo $sokket_first ? '' : 'hidden'; ?>>
			<p><?php echo esc_html( $sokket_client['intro'] ); ?></p>
			<pre class="sokket-pre"><code id="sokket-config-<?php echo esc_attr( $sokket_key ); ?>"><?php echo esc_html( $sokket_client['config'] ); ?></code></pre>
			<button type="button" class="button sokket-copy" data-copy-target="sokket-config-<?php echo esc_attr( $sokket_key ); ?>">
				<?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?>
			</button>
		</div>
		<?php $sokket_first = false; ?>
	<?php endforeach; ?>

	<p class="description">
		<?php esc_html_e( 'This plugin never connects to any AI provider. Your AI client connects to your site, authenticated with your token, and can only use the tools that token allows.', 'sokket-site-connector-for-mcp' ); ?>
	</p>
</div>
