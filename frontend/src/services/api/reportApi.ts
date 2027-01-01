import { apiClient } from '@/services/api/apiClient';
import type { ApiSuccess, ApiTaskReport, TaskReportFilters } from '@/services/api/contracts';

export const reportApi = {
  async tasks(filters: TaskReportFilters): Promise<ApiTaskReport> {
    const response = await apiClient.get<ApiSuccess<ApiTaskReport>>('/reports/tasks', { params: filters });
    return response.data.data;
  },
  async exportTasks(filters: TaskReportFilters): Promise<Blob> {
    const response = await apiClient.get<Blob>('/reports/tasks/export', { params: filters, responseType: 'blob', timeout: 0 });
    return response.data;
  },
};
