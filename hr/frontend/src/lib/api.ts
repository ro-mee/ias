import axios, { AxiosInstance, AxiosResponse } from 'axios'
import { getCookie, deleteCookie } from './cookies'
import toast from 'react-hot-toast'

// API Configuration
const API_BASE_URL = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000'

// Create axios instance
const api: AxiosInstance = axios.create({
  baseURL: API_BASE_URL,
  timeout: 30000,
  headers: {
    'Content-Type': 'application/json',
  },
})

// Request interceptor to add auth token
api.interceptors.request.use(
  (config) => {
    const token = getCookie('access_token')
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  },
  (error) => {
    return Promise.reject(error)
  }
)

// Response interceptor for error handling
api.interceptors.response.use(
  (response: AxiosResponse) => {
    return response
  },
  async (error) => {
    const originalRequest = error.config

    // Handle 401 Unauthorized
    if (error.response?.status === 401 && !originalRequest._retry) {
      originalRequest._retry = true

      try {
        // Try to refresh the token
        const refreshToken = getCookie('refresh_token')
        if (refreshToken) {
          const response = await axios.post(`${API_BASE_URL}/api/auth/refresh`, {
            refresh_token: refreshToken,
          })

          if (response.data.success) {
            const { access_token } = response.data.data
            document.cookie = `access_token=${access_token}; path=/; max-age=3600`
            originalRequest.headers.Authorization = `Bearer ${access_token}`
            return api(originalRequest)
          }
        }
      } catch (refreshError) {
        console.error('Token refresh failed:', refreshError)
      }

      // If refresh fails, logout user
      deleteCookie('access_token')
      deleteCookie('refresh_token')
      window.location.href = '/login'
      return Promise.reject(error)
    }

    // Handle other errors
    const message = error.response?.data?.message || error.message || 'An error occurred'
    
    if (error.response?.status >= 500) {
      toast.error('Server error. Please try again later.')
    } else if (error.response?.status === 429) {
      toast.error('Too many requests. Please try again later.')
    } else if (error.response?.status !== 401) {
      toast.error(message)
    }

    return Promise.reject(error)
  }
)

// API Methods
export const apiClient = {
  // Auth endpoints
  auth: {
    login: (data: any) => api.post('/auth/login', data),
    register: (data: any) => api.post('/auth/register', data),
    logout: (data: any) => api.post('/auth/logout', data),
    refresh: (data: any) => api.post('/auth/refresh', data),
    profile: () => api.get('/auth/profile'),
    updateProfile: (data: any) => api.put('/auth/profile', data),
    changePassword: (data: any) => api.post('/auth/change-password', data),
    forgotPassword: (data: any) => api.post('/auth/forgot-password', data),
    resetPassword: (data: any) => api.post('/auth/reset-password', data),
  },

  // Employee endpoints
  employees: {
    list: (params?: any) => api.get('/employees', { params }),
    get: (id: string) => api.get(`/employees/${id}`),
    create: (data: any) => api.post('/employees', data),
    update: (id: string, data: any) => api.put(`/employees/${id}`, data),
    delete: (id: string) => api.delete(`/employees/${id}`),
    search: (params: any) => api.get('/employees/search', { params }),
    profile: (id: string) => api.get(`/employees/${id}/profile`),
    updateProfile: (id: string, data: any) => api.put(`/employees/${id}/profile`, data),
    getSalary: (id: string) => api.get(`/employees/${id}/salary`),
    updateSalary: (id: string, data: any) => api.put(`/employees/${id}/salary`, data),
  },

  // Attendance endpoints
  attendance: {
    list: (params?: any) => api.get('/attendance', { params }),
    clockIn: (data: any) => api.post('/attendance/clock-in', data),
    clockOut: (data: any) => api.post('/attendance/clock-out', data),
    myRecords: (params?: any) => api.get('/attendance/my-records', { params }),
    update: (id: string, data: any) => api.put(`/attendance/${id}`, data),
    requestAdjustment: (id: string, data: any) => api.post(`/attendance/${id}/adjust`, data),
    approveAdjustment: (id: string, data: any) => api.put(`/attendance/${id}/approve`, data),
    summaryReport: (params?: any) => api.get('/attendance/reports/summary', { params }),
    monthlyReport: (params?: any) => api.get('/attendance/reports/monthly', { params }),
  },

  // Leave endpoints
  leaves: {
    list: (params?: any) => api.get('/leaves', { params }),
    getTypes: () => api.get('/leaves/types'),
    getBalance: () => api.get('/leaves/balance'),
    get: (id: string) => api.get(`/leaves/${id}`),
    create: (data: any) => api.post('/leaves', data),
    update: (id: string, data: any) => api.put(`/leaves/${id}`, data),
    delete: (id: string) => api.delete(`/leaves/${id}`),
    approve: (id: string, data: any) => api.put(`/leaves/${id}/approve`, data),
    reject: (id: string, data: any) => api.put(`/leaves/${id}/reject`, data),
    summaryReport: (params?: any) => api.get('/leaves/reports/summary', { params }),
    balanceReport: (params?: any) => api.get('/leaves/reports/balance', { params }),
  },

  // Payroll endpoints
  payroll: {
    list: (params?: any) => api.get('/payroll', { params }),
    getPeriods: () => api.get('/payroll/periods'),
    getPeriod: (id: string) => api.get(`/payroll/periods/${id}`),
    createPeriod: (data: any) => api.post('/payroll/periods', data),
    generate: (data: any) => api.post('/payroll/generate', data),
    get: (id: string) => api.get(`/payroll/${id}`),
    approve: (id: string, data: any) => api.put(`/payroll/${id}/approve`, data),
    getPayslip: (id: string) => api.get(`/payroll/${id}/payslip`),
    getSalaryStructure: (params?: any) => api.get('/payroll/salary-structure', { params }),
    createSalaryStructure: (data: any) => api.post('/payroll/salary-structure', data),
    updateSalaryStructure: (id: string, data: any) => api.put(`/payroll/salary-structure/${id}`, data),
  },

  // Recruitment endpoints
  recruitment: {
    jobs: {
      list: (params?: any) => api.get('/recruitment/jobs', { params }),
      get: (id: string) => api.get(`/recruitment/jobs/${id}`),
      create: (data: any) => api.post('/recruitment/jobs', data),
      update: (id: string, data: any) => api.put(`/recruitment/jobs/${id}`, data),
      delete: (id: string) => api.delete(`/recruitment/jobs/${id}`),
    },
    applicants: {
      list: (params?: any) => api.get('/recruitment/applicants', { params }),
      get: (id: string) => api.get(`/recruitment/applicants/${id}`),
      create: (data: any) => api.post('/recruitment/applicants', data),
      update: (id: string, data: any) => api.put(`/recruitment/applicants/${id}`, data),
    },
    applications: {
      list: (params?: any) => api.get('/recruitment/applications', { params }),
      get: (id: string) => api.get(`/recruitment/applications/${id}`),
      create: (data: any) => api.post('/recruitment/applications', data),
      updateStatus: (id: string, data: any) => api.put(`/recruitment/applications/${id}/status`, data),
    },
    interviews: {
      list: (params?: any) => api.get('/recruitment/interviews', { params }),
      create: (data: any) => api.post('/recruitment/interviews', data),
      update: (id: string, data: any) => api.put(`/recruitment/interviews/${id}`, data),
    },
  },

  // Performance endpoints
  performance: {
    cycles: {
      list: (params?: any) => api.get('/performance/cycles', { params }),
      get: (id: string) => api.get(`/performance/cycles/${id}`),
      create: (data: any) => api.post('/performance/cycles', data),
      update: (id: string, data: any) => api.put(`/performance/cycles/${id}`, data),
    },
    reviews: {
      list: (params?: any) => api.get('/performance/reviews', { params }),
      get: (id: string) => api.get(`/performance/reviews/${id}`),
      create: (data: any) => api.post('/performance/reviews', data),
      update: (id: string, data: any) => api.put(`/performance/reviews/${id}`, data),
      submit: (id: string, data: any) => api.put(`/performance/reviews/${id}/submit`, data),
      approve: (id: string, data: any) => api.put(`/performance/reviews/${id}/approve`, data),
    },
  },

  // Training endpoints
  training: {
    programs: {
      list: (params?: any) => api.get('/training/programs', { params }),
      get: (id: string) => api.get(`/training/programs/${id}`),
      create: (data: any) => api.post('/training/programs', data),
      update: (id: string, data: any) => api.put(`/training/programs/${id}`, data),
    },
    enrollments: {
      list: (params?: any) => api.get('/training/enrollments', { params }),
      enroll: (data: any) => api.post('/training/enroll', data),
      update: (id: string, data: any) => api.put(`/training/enrollments/${id}`, data),
    },
  },

  // Document endpoints
  documents: {
    list: (params?: any) => api.get('/documents', { params }),
    getCategories: () => api.get('/documents/categories'),
    get: (id: string) => api.get(`/documents/${id}`),
    create: (data: any) => api.post('/documents', data),
    update: (id: string, data: any) => api.put(`/documents/${id}`, data),
    delete: (id: string) => api.delete(`/documents/${id}`),
    download: (id: string) => api.get(`/documents/${id}/download`, { responseType: 'blob' }),
  },

  // Reports endpoints
  reports: {
    employees: (params?: any) => api.get('/reports/employees', { params }),
    attendance: (params?: any) => api.get('/reports/attendance', { params }),
    payroll: (params?: any) => api.get('/reports/payroll', { params }),
    leaves: (params?: any) => api.get('/reports/leaves', { params }),
    recruitment: (params?: any) => api.get('/reports/recruitment', { params }),
    performance: (params?: any) => api.get('/reports/performance', { params }),
    dashboard: (params?: any) => api.get('/reports/dashboard', { params }),
  },

  // Notifications endpoints
  notifications: {
    list: (params?: any) => api.get('/notifications', { params }),
    markAsRead: (id: string) => api.put(`/notifications/${id}/read`),
    markAllAsRead: () => api.put('/notifications/read-all'),
    delete: (id: string) => api.delete(`/notifications/${id}`),
  },

  // Admin endpoints
  admin: {
    systemInfo: () => api.get('/admin/system-info'),
    users: {
      list: (params?: any) => api.get('/admin/users', { params }),
      create: (data: any) => api.post('/admin/users', data),
      update: (id: string, data: any) => api.put(`/admin/users/${id}`, data),
      delete: (id: string) => api.delete(`/admin/users/${id}`),
      activate: (id: string) => api.put(`/admin/users/${id}/activate`),
      deactivate: (id: string) => api.put(`/admin/users/${id}/deactivate`),
    },
    settings: {
      get: () => api.get('/admin/settings'),
      update: (data: any) => api.put('/admin/settings', data),
    },
    auditLogs: (params?: any) => api.get('/admin/audit-logs', { params }),
    backup: () => api.post('/admin/backup'),
    restore: (data: any) => api.post('/admin/restore', data),
  },

  // Utility endpoints
  utils: {
    getTimezones: () => api.get('/utils/timezones'),
    getCurrencies: () => api.get('/utils/currencies'),
    getCountries: () => api.get('/utils/countries'),
    getDepartments: () => api.get('/utils/departments'),
    getPositions: () => api.get('/utils/positions'),
  },
}

export default api
