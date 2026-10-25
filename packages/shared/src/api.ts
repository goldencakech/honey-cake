import axios, { AxiosError, type AxiosInstance } from 'axios';
import type { ApiEnvelope, Page } from './types';

export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public details: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

interface ClientOptions {
  baseURL: string;
  getToken: () => string | null;
  /** Dipanggil saat API mengembalikan status ini (mis. 401 / 410). */
  onAuthError?: (error: ApiError) => void;
}

export interface ApiClient {
  http: AxiosInstance;
  get<T>(url: string, params?: Record<string, unknown>): Promise<T>;
  page<T>(url: string, params?: Record<string, unknown>): Promise<Page<T>>;
  post<T>(url: string, body?: unknown): Promise<T>;
  put<T>(url: string, body?: unknown): Promise<T>;
  patch<T>(url: string, body?: unknown): Promise<T>;
  del(url: string): Promise<void>;
}

function cleanParams(params?: Record<string, unknown>) {
  if (!params) return undefined;
  return Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== ''),
  );
}

export function createApiClient({ baseURL, getToken, onAuthError }: ClientOptions): ApiClient {
  const http = axios.create({
    baseURL,
    timeout: 15000,
    headers: { Accept: 'application/json' },
  });

  http.interceptors.request.use((config) => {
    const token = getToken();
    if (token) config.headers.Authorization = `Bearer ${token}`;
    return config;
  });

  http.interceptors.response.use(
    (response) => response,
    (error: AxiosError<{ error?: { code: string; message: string; details?: Record<string, string[]> } }>) => {
      const status = error.response?.status ?? 0;
      const body = error.response?.data?.error;
      const apiError = new ApiError(
        status,
        body?.code ?? (status === 0 ? 'NETWORK_ERROR' : 'HTTP_ERROR'),
        body?.message ?? (status === 0 ? 'Tidak dapat terhubung ke server.' : 'Terjadi kesalahan.'),
        body?.details ?? {},
      );
      if (onAuthError && (status === 401 || status === 410)) onAuthError(apiError);
      return Promise.reject(apiError);
    },
  );

  return {
    http,
    async get<T>(url: string, params?: Record<string, unknown>) {
      const res = await http.get<ApiEnvelope<T>>(url, { params: cleanParams(params) });
      return res.data.data;
    },
    async page<T>(url: string, params?: Record<string, unknown>) {
      const res = await http.get<ApiEnvelope<T[]>>(url, { params: cleanParams(params) });
      return { items: res.data.data, nextCursor: res.data.meta?.nextCursor ?? null };
    },
    async post<T>(url: string, body?: unknown) {
      const res = await http.post<ApiEnvelope<T>>(url, body ?? {});
      return res.data?.data;
    },
    async put<T>(url: string, body?: unknown) {
      const res = await http.put<ApiEnvelope<T>>(url, body ?? {});
      return res.data.data;
    },
    async patch<T>(url: string, body?: unknown) {
      const res = await http.patch<ApiEnvelope<T>>(url, body ?? {});
      return res.data.data;
    },
    async del(url: string) {
      await http.delete(url);
    },
  };
}

export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  if (error instanceof Error) return error.message;
  return 'Terjadi kesalahan.';
}
