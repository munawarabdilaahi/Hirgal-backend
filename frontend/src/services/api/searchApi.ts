import { apiClient } from '@/services/api/apiClient';
import type { ApiSearchResults, ApiSuccess } from '@/services/api/contracts';

export const searchApi = {
  async search(term: string, signal?: AbortSignal): Promise<ApiSearchResults> {
    const response = await apiClient.get<ApiSuccess<ApiSearchResults>>('/search', { params: { q: term }, ...(signal ? { signal } : {}) });
    return response.data.data;
  },
};
