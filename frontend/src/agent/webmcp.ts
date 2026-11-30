/**
 * WebMCP tool registration for in-browser agents.
 *
 * The API is still emerging, so registration is feature-detected and never
 * throws on browsers without modelContext. Tools are read-only public helpers;
 * no backend, customer or private ERP capability is exposed.
 */

interface WebMcpTool {
  name: string;
  description: string;
  inputSchema: Record<string, unknown>;
  execute: (input?: Record<string, unknown>) => Promise<string> | string;
}

const PUBLIC_PAGES = [
  '/', '/properties', '/agencies', '/guide', '/gallery', '/maps', '/services',
  '/about', '/contact', '/terms', '/llms.txt', '/sitemap.xml',
];

export function registerWebMcpTools(): void {
  if (typeof window === 'undefined') return;
  const nav = navigator as Navigator & { modelContext?: { registerTool?: (tool: WebMcpTool) => void } };
  const register = nav.modelContext?.registerTool;
  if (typeof register !== 'function') return;

  const tools: WebMcpTool[] = [
    {
      name: 'get_business_info',
      description: 'Return TaisarTownHub verified business name, contact details and address.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      execute: () => JSON.stringify({
        name: 'TaisarTownHub',
        email: 'contact@taisartownhub.com',
        telephone: '+923218292831',
        address: 'Executive Tower 4B, Main Northern Bypass Road, Scheme 45 Entrance, Karachi, Sindh, Pakistan',
        site: window.location.origin,
      }),
    },
    {
      name: 'list_public_pages',
      description: 'List public pages available on taisartownhub.com.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      execute: () => JSON.stringify({ pages: PUBLIC_PAGES }),
    },
    {
      name: 'open_page',
      description: 'Open a public TaisarTownHub page by path.',
      inputSchema: {
        type: 'object',
        properties: { path: { type: 'string', description: 'Public path, e.g. /properties' } },
        required: ['path'],
        additionalProperties: false,
      },
      execute: (input) => {
        const raw = typeof input?.path === 'string' ? input.path : '/';
        const path = PUBLIC_PAGES.includes(raw) ? raw : '/';
        window.location.assign(path);
        return `Opening ${path}`;
      },
    },
  ];

  for (const tool of tools) {
    try {
      register.call(nav.modelContext, tool);
    } catch {
      /* Registration is optional; never break page rendering. */
    }
  }
}
