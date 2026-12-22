import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { mcpApi, McpSettings, McpSwitches } from '../services/api';

export const MCP_SETTINGS_KEY = ['mcp-settings'] as const;

/**
 * Read the MCP switches plus the derived fields the settings tab shows
 * (endpoint, username, tool counts, WordPress support).
 */
export function useMcpSettings() {
  return useQuery({
    queryKey: MCP_SETTINGS_KEY,
    queryFn: async (): Promise<McpSettings> => {
      const response = await mcpApi.get();
      return response.data.data;
    },
    staleTime: 0,
  });
}

/**
 * Save the MCP switches. The response carries what the server really stored
 * (it clears Edit and Delete when no way in is open), so it replaces the cache.
 */
export function useSaveMcpSettings() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (switches: Partial<McpSwitches>): Promise<McpSettings> => {
      const response = await mcpApi.update(switches);
      return response.data.data;
    },
    onSuccess: (data) => {
      queryClient.setQueryData(MCP_SETTINGS_KEY, data);
    },
  });
}
