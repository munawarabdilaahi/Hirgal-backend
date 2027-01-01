import { apiClient } from '@/services/api/apiClient';
import type { ApiDashboardSummary, ApiSuccess } from '@/services/api/contracts';

export const dashboardApi = {
  async summary(): Promise<ApiDashboardSummary> {
    const response = await apiClient.get<ApiSuccess<ApiDashboardSummary>>('/dashboard/summary');
    return response.data.data;
  },
};
