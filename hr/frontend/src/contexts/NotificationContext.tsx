'use client'

import React, { createContext, useContext, useReducer, useEffect, ReactNode } from 'react'
import { apiClient } from '@/lib/api'

// Types
interface Notification {
  id: string
  title: string
  message: string
  type: 'info' | 'success' | 'warning' | 'error'
  category?: string
  action_url?: string
  is_read: boolean
  priority: 'low' | 'medium' | 'high' | 'urgent'
  created_at: string
}

interface NotificationState {
  notifications: Notification[]
  unreadCount: number
  isLoading: boolean
}

interface NotificationContextType extends NotificationState {
  fetchNotifications: () => Promise<void>
  markAsRead: (id: string) => Promise<void>
  markAllAsRead: () => Promise<void>
  deleteNotification: (id: string) => Promise<void>
  addNotification: (notification: Omit<Notification, 'id' | 'created_at' | 'is_read'>) => void
  clearNotifications: () => void
}

// Action types
type NotificationAction =
  | { type: 'SET_LOADING'; payload: boolean }
  | { type: 'SET_NOTIFICATIONS'; payload: Notification[] }
  | { type: 'ADD_NOTIFICATION'; payload: Notification }
  | { type: 'UPDATE_NOTIFICATION'; payload: { id: string; updates: Partial<Notification> } }
  | { type: 'REMOVE_NOTIFICATION'; payload: string }
  | { type: 'CLEAR_NOTIFICATIONS' }

// Initial state
const initialState: NotificationState = {
  notifications: [],
  unreadCount: 0,
  isLoading: false,
}

// Reducer
function notificationReducer(state: NotificationState, action: NotificationAction): NotificationState {
  switch (action.type) {
    case 'SET_LOADING':
      return {
        ...state,
        isLoading: action.payload,
      }
    case 'SET_NOTIFICATIONS':
      const unreadCount = action.payload.filter(n => !n.is_read).length
      return {
        ...state,
        notifications: action.payload,
        unreadCount,
        isLoading: false,
      }
    case 'ADD_NOTIFICATION':
      const newNotifications = [action.payload, ...state.notifications]
      const newUnreadCount = newNotifications.filter(n => !n.is_read).length
      return {
        ...state,
        notifications: newNotifications,
        unreadCount: newUnreadCount,
      }
    case 'UPDATE_NOTIFICATION':
      const updatedNotifications = state.notifications.map(notification =>
        notification.id === action.payload.id
          ? { ...notification, ...action.payload.updates }
          : notification
      )
      const updatedUnreadCount = updatedNotifications.filter(n => !n.is_read).length
      return {
        ...state,
        notifications: updatedNotifications,
        unreadCount: updatedUnreadCount,
      }
    case 'REMOVE_NOTIFICATION':
      const filteredNotifications = state.notifications.filter(
        notification => notification.id !== action.payload
      )
      const filteredUnreadCount = filteredNotifications.filter(n => !n.is_read).length
      return {
        ...state,
        notifications: filteredNotifications,
        unreadCount: filteredUnreadCount,
      }
    case 'CLEAR_NOTIFICATIONS':
      return {
        ...state,
        notifications: [],
        unreadCount: 0,
      }
    default:
      return state
  }
}

// Context
const NotificationContext = createContext<NotificationContextType | undefined>(undefined)

// Provider
export function NotificationProvider({ children }: { children: ReactNode }) {
  const [state, dispatch] = useReducer(notificationReducer, initialState)

  // Fetch notifications
  const fetchNotifications = async () => {
    try {
      dispatch({ type: 'SET_LOADING', payload: true })
      const response = await apiClient.notifications.list()
      
      if (response.data.success) {
        dispatch({ type: 'SET_NOTIFICATIONS', payload: response.data.data })
      }
    } catch (error) {
      console.error('Failed to fetch notifications:', error)
      dispatch({ type: 'SET_LOADING', payload: false })
    }
  }

  // Mark notification as read
  const markAsRead = async (id: string) => {
    try {
      await apiClient.notifications.markAsRead(id)
      dispatch({
        type: 'UPDATE_NOTIFICATION',
        payload: { id, updates: { is_read: true } }
      })
    } catch (error) {
      console.error('Failed to mark notification as read:', error)
    }
  }

  // Mark all notifications as read
  const markAllAsRead = async () => {
    try {
      await apiClient.notifications.markAllAsRead()
      const updatedNotifications = state.notifications.map(notification => ({
        ...notification,
        is_read: true
      }))
      dispatch({ type: 'SET_NOTIFICATIONS', payload: updatedNotifications })
    } catch (error) {
      console.error('Failed to mark all notifications as read:', error)
    }
  }

  // Delete notification
  const deleteNotification = async (id: string) => {
    try {
      await apiClient.notifications.delete(id)
      dispatch({ type: 'REMOVE_NOTIFICATION', payload: id })
    } catch (error) {
      console.error('Failed to delete notification:', error)
    }
  }

  // Add notification (local)
  const addNotification = (notification: Omit<Notification, 'id' | 'created_at' | 'is_read'>) => {
    const newNotification: Notification = {
      ...notification,
      id: Date.now().toString(),
      created_at: new Date().toISOString(),
      is_read: false,
    }
    dispatch({ type: 'ADD_NOTIFICATION', payload: newNotification })
  }

  // Clear all notifications
  const clearNotifications = () => {
    dispatch({ type: 'CLEAR_NOTIFICATIONS' })
  }

  // Auto-refresh notifications
  useEffect(() => {
    // Initial fetch
    fetchNotifications()

    // Set up polling for new notifications
    const interval = setInterval(fetchNotifications, 60000) // Every minute

    return () => clearInterval(interval)
  }, [])

  const value: NotificationContextType = {
    ...state,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    deleteNotification,
    addNotification,
    clearNotifications,
  }

  return <NotificationContext.Provider value={value}>{children}</NotificationContext.Provider>
}

// Hook
export function useNotifications() {
  const context = useContext(NotificationContext)
  if (context === undefined) {
    throw new Error('useNotifications must be used within a NotificationProvider')
  }
  return context
}
