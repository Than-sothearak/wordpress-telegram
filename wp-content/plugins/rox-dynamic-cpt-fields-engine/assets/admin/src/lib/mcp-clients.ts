/**
 * Connection snippets for the AI clients listed in Settings > MCP.
 *
 * Pure functions: given the MCP endpoint and the WordPress username they return
 * the config an AI client needs. The Application Password is never filled in,
 * the user pastes their own.
 */

import { __ } from './i18n';

/** Name the server gets in the client's config. */
export const MCP_SERVER_NAME = 'rox-dynamic-fields';

/**
 * Node connector package. Pinned on purpose: it ships often, so bump it
 * deliberately instead of following `@latest`.
 */
export const NODE_CONNECTOR_PACKAGE = '@automattic/mcp-wordpress-remote@0.5.5';

export const PASSWORD_PLACEHOLDER = 'your-application-password';

export type McpClientId =
  | 'claude-desktop'
  | 'claude-code'
  | 'cursor'
  | 'vscode'
  | 'continue'
  | 'other';

/** `node`: a local `npx` bridge. `http`: the client calls the endpoint itself. */
export type McpMethod = 'node' | 'http';

export interface McpClient {
  id: McpClientId;
  label: string;
  /** Where the user pastes the snippet. */
  file: string;
  /** JSON key that holds the servers. */
  root: 'mcpServers' | 'servers';
  /** Continue lists its servers in YAML, the others in JSON. */
  format: 'json' | 'yaml';
  /** Whether the client takes a remote URL in its config. */
  supportsHttp: boolean;
  /** Whether the client has a one-line `claude mcp add` command. */
  cli?: boolean;
  /** `type` written next to a Node entry. */
  nodeType?: 'stdio';
  /** `type` written next to an HTTP entry. */
  httpType?: 'http' | 'streamable-http';
  /** `tools` written in every entry (Copilot's format lists the tools to make available). */
  tools?: string[];
}

export const MCP_CLIENTS: McpClient[] = [
  {
    id: 'claude-desktop',
    label: 'Claude Desktop',
    file: __(
      'claude_desktop_config.json (macOS: ~/Library/Application Support/Claude/, Windows: %APPDATA%\\Claude\\)',
      'rox-dynamic-cpt-fields-engine'
    ),
    root: 'mcpServers',
    format: 'json',
    supportsHttp: false,
  },
  {
    id: 'claude-code',
    label: 'Claude Code',
    file: __('.mcp.json in your project, or ~/.claude.json', 'rox-dynamic-cpt-fields-engine'),
    root: 'mcpServers',
    format: 'json',
    supportsHttp: true,
    cli: true,
    httpType: 'http',
  },
  {
    id: 'cursor',
    label: 'Cursor',
    file: '~/.cursor/mcp.json',
    root: 'mcpServers',
    format: 'json',
    supportsHttp: true,
  },
  {
    id: 'vscode',
    label: 'VS Code (Copilot)',
    // Copilot's own format. The older .vscode/mcp.json with a `servers` root belongs to
    // VS Code's Local harness, which VS Code deprecates and removes in February 2027.
    file: __(
      '.mcp.json at your workspace root (shared), or ~/.copilot/mcp-config.json (just for you)',
      'rox-dynamic-cpt-fields-engine'
    ),
    root: 'mcpServers',
    format: 'json',
    supportsHttp: true,
    nodeType: 'stdio',
    httpType: 'http',
    tools: ['*'],
  },
  {
    id: 'continue',
    label: 'Continue',
    file: __(
      'a new file .continue/mcpServers/rox-dynamic-fields.yaml (to use ~/.continue/config.yaml instead, copy only the mcpServers part)',
      'rox-dynamic-cpt-fields-engine'
    ),
    root: 'mcpServers',
    format: 'yaml',
    supportsHttp: true,
    httpType: 'streamable-http',
  },
  {
    id: 'other',
    label: __('Other', 'rox-dynamic-cpt-fields-engine'),
    file: __("your client's MCP configuration file", 'rox-dynamic-cpt-fields-engine'),
    root: 'mcpServers',
    format: 'json',
    supportsHttp: true,
  },
];

/** The method that will really be used: a client without URL support always gets `node`. */
export function resolveMethod(client: McpClient, wanted: McpMethod): McpMethod {
  return wanted === 'http' && !client.supportsHttp ? 'node' : wanted;
}

function authorizationHeader(username: string): string {
  return `Basic <base64 of ${username}:${PASSWORD_PLACEHOLDER}>`;
}

function buildJson(client: McpClient, method: McpMethod, endpoint: string, username: string): string {
  const entry: Record<string, unknown> =
    method === 'node'
      ? {
          ...(client.nodeType ? { type: client.nodeType } : {}),
          command: 'npx',
          args: ['-y', NODE_CONNECTOR_PACKAGE],
          env: {
            WP_API_URL: endpoint,
            WP_API_USERNAME: username,
            WP_API_PASSWORD: PASSWORD_PLACEHOLDER,
          },
          ...(client.tools ? { tools: client.tools } : {}),
        }
      : {
          ...(client.httpType ? { type: client.httpType } : {}),
          url: endpoint,
          headers: { Authorization: authorizationHeader(username) },
          ...(client.tools ? { tools: client.tools } : {}),
        };

  return JSON.stringify({ [client.root]: { [MCP_SERVER_NAME]: entry } }, null, 2);
}

/**
 * A complete Continue block file. A file in `.continue/mcpServers/` needs the `name`,
 * `version` and `schema` header (Continue docs, MCP deep dive); config.yaml already has one,
 * so there only the `mcpServers` part is copied.
 *
 * Strings go through `JSON.stringify`: a JSON string is a valid quoted YAML string.
 */
function buildYaml(method: McpMethod, endpoint: string, username: string): string {
  const lines = [
    `name: ${MCP_SERVER_NAME}`,
    'version: 0.0.1',
    'schema: v1',
    'mcpServers:',
    `  - name: ${MCP_SERVER_NAME}`,
  ];

  if (method === 'node') {
    lines.push(
      '    command: npx',
      '    args:',
      '      - "-y"',
      `      - ${JSON.stringify(NODE_CONNECTOR_PACKAGE)}`,
      '    env:',
      `      WP_API_URL: ${JSON.stringify(endpoint)}`,
      `      WP_API_USERNAME: ${JSON.stringify(username)}`,
      `      WP_API_PASSWORD: ${JSON.stringify(PASSWORD_PLACEHOLDER)}`
    );
  } else {
    lines.push(
      '    type: streamable-http',
      `    url: ${JSON.stringify(endpoint)}`,
      '    requestOptions:',
      '      headers:',
      `        Authorization: ${JSON.stringify(authorizationHeader(username))}`
    );
  }

  return lines.join('\n');
}

/** The config block the user pastes into the client's file. */
export function buildConfigSnippet(
  client: McpClient,
  method: McpMethod,
  endpoint: string,
  username: string
): string {
  const effective = resolveMethod(client, method);
  const user = username || 'your-username';

  return client.format === 'yaml'
    ? buildYaml(effective, endpoint, user)
    : buildJson(client, effective, endpoint, user);
}

/** One-line terminal command, or `null` for clients that have none. */
export function buildCliCommand(
  client: McpClient,
  method: McpMethod,
  endpoint: string,
  username: string
): string | null {
  if (!client.cli) {
    return null;
  }

  const user = username || 'your-username';

  if (resolveMethod(client, method) === 'http') {
    return [
      `claude mcp add --transport http ${MCP_SERVER_NAME}`,
      shellQuote(endpoint),
      '--header',
      shellQuote(`Authorization: ${authorizationHeader(user)}`),
    ].join(' ');
  }

  return [
    `claude mcp add ${MCP_SERVER_NAME}`,
    '-e',
    shellQuote(`WP_API_URL=${endpoint}`),
    '-e',
    shellQuote(`WP_API_USERNAME=${user}`),
    '-e',
    shellQuote(`WP_API_PASSWORD=${PASSWORD_PLACEHOLDER}`),
    `-- npx -y ${NODE_CONNECTOR_PACKAGE}`,
  ].join(' ');
}

/**
 * Quote a value for a shell command line.
 *
 * Values made only of safe characters are left as they are, so the common
 * command stays easy to read. Anything else goes inside single quotes: a space
 * in a username, or the `?` of a plain-permalink URL. Checked in real bash and
 * PowerShell, where both read those literally.
 *
 * WordPress usernames hold only letters, digits, space and `_ . - @`
 * (`wp_insert_user`), so a quote or `$` cannot appear in one. If a value ever
 * has a single quote it is escaped the bash and zsh way (`'\''`); PowerShell 5.1
 * reads that differently and also mangles a double quote, so such a value would
 * not work there.
 */
export function shellQuote(value: string): string {
  if (/^[A-Za-z0-9_@%+=:,./-]+$/.test(value)) {
    return value;
  }

  return `'${value.replace(/'/g, `'\\''`)}'`;
}
