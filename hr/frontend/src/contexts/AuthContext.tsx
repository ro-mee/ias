'use client'

import React, { createContext, useContext, useReducer, useEffect, ReactNode } from 'react'
import { api } from '@/lib/api'
import { setCookie, deleteCookie, getCookie } from '@/lib/cookies'
import toast from 'react-hot-toast'

// Types
interface User {
  id: string
  email: string
  role: string
  two_factor_enabled: boolean
  employee?: {
    id: string
    first_name: string
    last_name: string
    full_name: string
    department_name?: string
    position_title?: string
  }
  permissions?: string[]
}

interface AuthState {
  user: User | null
  isAuthenticated: boolean
  isLoading: boolean
  error: string | null
}

interface AuthContextType extends AuthState {
  login: (email: string, password: string, rememberMe?: boolean) => Promise<void>
  register: (userData: any) => Promise<void>
  logout: () => void
  refreshToken: () => Promise<void>
  updateProfile: (userData: any) => Promise<void>
  changePassword: (currentPassword: string, newPassword: string) => Promise<void>
  forgotPassword: (email: string) => Promise<void>
  resetPassword: (token: string, newPassword: string) => Promise<void>
  clearError: () => void
}

// Action types
type AuthAction =
  | { type: 'AUTH_START' }
  | { type: 'AUTH_SUCCESS'; payload: User }
  | { type: 'AUTH_FAILURE'; payload: string }
  | { type: 'LOGOUT' }
  | { type: 'CLEAR_ERROR' }
  | { type: 'UPDATE_USER'; payload: Partial<User> }

// Initial state
const initialState: AuthState = {
  user: null,
  isAuthenticated: false,
  isLoading: false,
  error: null,
}

// Reducer
function authReducer(state: AuthState, action: AuthAction): AuthState {
  switch (action.type) {
    case 'AUTH_START':
      return {
        ...state,
        isLoading: true,
        error: null,
      }
    case 'AUTH_SUCCESS':
      return {
        ...state,
        user: action.payload,
        isAuthenticated: true,
        isLoading: false,
        error: null,
      }
    case 'AUTH_FAILURE':
      return {
        ...state,
        user: null,
        isAuthenticated: false,
        isLoading: false,
        error: action.payload,
      }
    case 'LOGOUT':
      return {
        ...state,
        user: null,
        isAuthenticated: false,
        isLoading: false,
        error: null,
      }
    case 'CLEAR_ERROR':
      return {
        ...state,
        error: null,
      }
    case 'UPDATE_USER':
      return {
        ...state,
        user: state.user ? { ...state.user, ...action.payload } : null,
      }
    default:
      return state
  }
}

// Context
const AuthContext = createContext<AuthContextType | undefined>(undefined)

// Provider
export function AuthProvider({ children }: { children: ReactNode }) {
  const [state, dispatch] = useReducer(authReducer, initialState)

  // Check for existing session on mount
  useEffect(() => {
    const token = getCookie('access_token')
    if (token) {
      validateToken()
    }
  }, [])

  // Validate token and get user info
  const validateToken = async () => {
    try {
      dispatch({ type: 'AUTH_START' })
      
      const response = await api.get('/auth/profile')
      
      if (response.data.success) {
        dispatch({ type: 'AUTH_SUCCESS', payload: response.data.data })
      } else {
        throw new Error('Invalid session')
      }
    } catch (error) {
      console.error('Token validation failed:', error)
      logout()
    }
  }

  // Login
  const login = async (email: string, password: string, rememberMe = false) => {
    try {
      dispatch({ type: 'AUTH_START' })
      
      const response = await api.post('/auth/login', {
        email,
        password,
        remember_me: rememberMe,
      })
      
      if (response.data.success) {
        const { access_token, refresh_token, user } = response.data.data
        
        // Store tokens
        setCookie('access_token', access_token, rememberMe ? 7 : 1)
        if (rememberMe) {
          setCookie('refresh_token', refresh_token, 7)
        }
        
        // Set default auth header
        api.defaults.headers.common['Authorization'] = `Bearer ${access_token}`
        
        dispatch({ type: 'AUTH_SUCCESS', payload: user })
        toast.success('Login successful!')
      } else {
        throw new Error(response.data.message || 'Login failed')
      }
    } catch (error: any) {
      const message = error.response?.data?.message || error.message || 'Login failed'
      dispatch({ type: 'AUTH_FAILURE', payload: message })
      toast.error(message)
      throw error
    }
  }

  // Register
  const register = async (userData: any) => {
    try {
      dispatch({ type: 'AUTH_START' })
      
      const response = await api.post('/auth/register', userData)
      
      if (response.data.success) {
        toast.success(response.data.message || 'Registration successful!')
      } else {
        throw new Error(response.data.message || 'Registration failed')
      }
    } catch (error: any) {
      const message = error.response?.data?.message || error.message || 'Registration failed'
      dispatch({ type: 'AUTH_FAILURE', payload: message })
      toast.error(message)
      throw error
    }
  }

  // Logout
  const logout = () => {
    try {
      const refreshToken = getCookie('refresh_token')
      if (refreshToken) {
        api.post('/auth/logout', { refresh_token: refreshToken }).catch(() => {
          // Ignore errors during logout
        })
      }
    } catch (error) {
      // Ignore errors during logout
    } finally {
      // Clean up
      deleteCookie('access_token')
      deleteCookie('refresh_token')
      delete api.defaults.headers.common['Authorization']
      
      dispatch({ type: 'LOGOUT' })
      toast.success('Logged out successfully')
    }
  }

  // Refresh token
  const refreshToken = async () => {
    try {
      const refreshToken = getCookie('refresh_token')
      if (!refreshToken) {
        throw new Error('No refresh token available')
      }
      
      const response = await api.post('/auth/refresh', {
        refresh_token: refreshToken,
      })
      
      if (response.data.success) {
        const { access_token } = response.data.data
        
        // Update access token
        setCookie('access_token', access_token, 1)
        api.defaults.headers.common['Authorization'] = `Bearer ${access_token}`
        
        return true
      } else {
        throw new Error('Token refresh failed')
      }
    } catch (error) {
      console.error('Token refresh failed:', error)
      logout()
      return false
    }
  }

  // Update profile
  const updateProfile = async (userData: any) => {
    try {
      const response = await api.put('/auth/profile', userData)
      
      if (response.data.success) {
        dispatch({ type: 'UPDATE_USER', payload: userData })
        toast.success('Profile updated successfully!')
      } else {
        throw new Error(response.data.message || 'Profile update failed')
      }
    } catch (error: any) {
      const message = error.response?.data?.message || error.message || 'Profile update failed'
      toast.error(message)
      throw error
    }
  }

  // Change password
  const changePassword = async (currentPassword: string, newPassword: string) => {
    try {
      const response = await api.post('/auth/change-password', {
        current_password: currentPassword,
        new_password: newPassword,
        confirm_password: newPassword,
      })
      
      if (response.data.success) {
        toast.success('Password changed successfully!')
      } else {
        throw new Error(response.data.message || 'Password change failed')
      }
    } catch (error: any) {
      const message = error.response?.data?.message || error.message || 'Password change failed'
      toast.error(message)
      throw error
    }
  }

  // Forgot password
  const forgotPassword = async (email: string) => {
    try {
      const response = await api.post('/auth/forgot-password', { email })
      
      if (response.data.success) {
        toast.success(response.data.message || 'Password reset email sent!')
      } else {
        throw new Error(response.data.message || 'Failed to send reset email')
      }
    } catch (error: any) {
      const message = error.response?.data?.message || error.message || 'Failed to send reset email'
      toast.error(message)
      throw error
    }
  }

  // Reset password
  const resetPassword = async (token: string, newPassword: string) => {
    try {
      const response = await api.post('/auth/reset-password', {
        token,
        new_password: newPassword,
        confirm_password: newPassword,
      })
      
      if (response.data.success) {
        toast.success(response.data.message || 'Password reset successful!')
      } else {
        throw new Error(response.data.message || 'Password reset failed')
      }
    } catch (error: any) {
      const message = error.response?.data?.message || error.message || 'Password reset failed'
      toast.error(message)
      throw error
    }
  }

  // Clear error
  const clearError = () => {
    dispatch({ type: 'CLEAR_ERROR' })
  }

  const value: AuthContextType = {
    ...state,
    login,
    register,
    logout,
    refreshToken,
    updateProfile,
    changePassword,
    forgotPassword,
    resetPassword,
    clearError,
  }

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

// Hook
export function useAuth() {
  const context = useContext(AuthContext)
  if (context === undefined) {
    throw new Error('useAuth must be used within an AuthProvider')
  }
  return context
}
