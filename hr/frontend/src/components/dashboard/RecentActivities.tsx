'use client'

import { useQuery } from 'react-query'
import { format } from 'date-fns'
import {
  UserGroupIcon,
  CalendarIcon,
  DocumentTextIcon,
  CurrencyDollarIcon,
  AcademicCapIcon,
  BuildingOfficeIcon,
  ChartBarIcon,
  CheckCircleIcon,
  XCircleIcon,
  ClockIcon,
} from '@heroicons/react/24/outline'

interface Activity {
  id: string
  type: 'employee' | 'attendance' | 'leave' | 'payroll' | 'training' | 'recruitment' | 'performance'
  title: string
  description: string
  user: string
  timestamp: string
  status: 'success' | 'pending' | 'failed' | 'completed'
}

export default function RecentActivities() {
  // Mock data for recent activities
  // In production, this would fetch from API
  const { data: activities, isLoading } = useQuery(
    'recent-activities',
    async () => {
      // Simulate API call
      return new Promise<Activity[]>((resolve) => {
        setTimeout(() => {
          resolve([
            {
              id: '1',
              type: 'employee',
              title: 'New Employee Onboarded',
              description: 'John Smith was successfully onboarded to the Engineering department',
              user: 'Sarah Johnson',
              timestamp: new Date(Date.now() - 1000 * 60 * 30).toISOString(),
              status: 'success',
            },
            {
              id: '2',
              type: 'leave',
              title: 'Leave Request Approved',
              description: 'Mike Wilson\'s annual leave request for 5 days has been approved',
              user: 'David Brown',
              timestamp: new Date(Date.now() - 1000 * 60 * 60 * 2).toISOString(),
              status: 'success',
            },
            {
              id: '3',
              type: 'attendance',
              title: 'Attendance Anomaly Detected',
              description: '3 employees were marked as absent without prior notification',
              user: 'System',
              timestamp: new Date(Date.now() - 1000 * 60 * 60 * 4).toISOString(),
              status: 'failed',
            },
            {
              id: '4',
              type: 'payroll',
              title: 'Payroll Processing Started',
              description: 'Monthly payroll processing for October 2024 has been initiated',
              user: 'Finance Team',
              timestamp: new Date(Date.now() - 1000 * 60 * 60 * 6).toISOString(),
              status: 'pending',
            },
            {
              id: '5',
              type: 'recruitment',
              title: 'New Job Application',
              description: '15 new applications received for Senior Developer position',
              user: 'Recruitment System',
              timestamp: new Date(Date.now() - 1000 * 60 * 60 * 8).toISOString(),
              status: 'success',
            },
            {
              id: '6',
              type: 'training',
              title: 'Training Program Completed',
              description: 'Leadership Development program completed by 12 employees',
              user: 'HR Department',
              timestamp: new Date(Date.now() - 1000 * 60 * 60 * 12).toISOString(),
              status: 'completed',
            },
            {
              id: '7',
              type: 'performance',
              title: 'Performance Review Scheduled',
              description: 'Q3 performance reviews scheduled for next week',
              user: 'Performance Team',
              timestamp: new Date(Date.now() - 1000 * 60 * 60 * 24).toISOString(),
              status: 'pending',
            },
          ])
        }, 500)
      })
    },
    {
      staleTime: 5 * 60 * 1000, // 5 minutes
    }
  )

  const getActivityIcon = (type: string) => {
    const iconMap = {
      employee: UserGroupIcon,
      attendance: CalendarIcon,
      leave: DocumentTextIcon,
      payroll: CurrencyDollarIcon,
      training: AcademicCapIcon,
      recruitment: BuildingOfficeIcon,
      performance: ChartBarIcon,
    }
    return iconMap[type as keyof typeof iconMap] || ClockIcon
  }

  const getStatusIcon = (status: string) => {
    const iconMap = {
      success: CheckCircleIcon,
      pending: ClockIcon,
      failed: XCircleIcon,
      completed: CheckCircleIcon,
    }
    return iconMap[status as keyof typeof iconMap] || ClockIcon
  }

  const getStatusColorClasses = (status: string) => {
    const colorMap = {
      success: 'text-green-500 bg-green-50 dark:bg-green-900/20',
      pending: 'text-yellow-500 bg-yellow-50 dark:bg-yellow-900/20',
      failed: 'text-red-500 bg-red-50 dark:bg-red-900/20',
      completed: 'text-blue-500 bg-blue-50 dark:bg-blue-900/20',
    }
    return colorMap[status as keyof typeof colorMap] || 'text-gray-500 bg-gray-50 dark:bg-gray-900/20'
  }

  if (isLoading) {
    return (
      <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <h3 className="text-lg font-medium text-gray-900 dark:text-white mb-4">
          Recent Activities
        </h3>
        <div className="space-y-4">
          {[1, 2, 3, 4].map((i) => (
            <div key={i} className="animate-pulse">
              <div className="flex items-start space-x-3">
                <div className="flex-shrink-0 bg-gray-200 dark:bg-gray-700 rounded-full p-2">
                  <div className="h-5 w-5 bg-gray-300 dark:bg-gray-600 rounded-full"></div>
                </div>
                <div className="flex-1 min-w-0">
                  <div className="h-4 bg-gray-200 dark:bg-gray-700 rounded w-3/4 mb-2"></div>
                  <div className="h-3 bg-gray-200 dark:bg-gray-700 rounded w-full mb-2"></div>
                  <div className="h-3 bg-gray-200 dark:bg-gray-700 rounded w-1/2"></div>
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>
    )
  }

  return (
    <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
      <div className="flex items-center justify-between mb-4">
        <h3 className="text-lg font-medium text-gray-900 dark:text-white">
          Recent Activities
        </h3>
        <button className="text-sm text-primary-600 hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300">
          View All
        </button>
      </div>

      <div className="space-y-4">
        {activities?.slice(0, 5).map((activity) => (
          <div key={activity.id} className="flex items-start space-x-3">
            <div className={`flex-shrink-0 rounded-full p-2 ${getStatusColorClasses(activity.status)}`}>
              <getActivityIcon(activity.type) className="h-5 w-5" />
            </div>
            <div className="flex-1 min-w-0">
              <div className="flex items-center space-x-2">
                <p className="text-sm font-medium text-gray-900 dark:text-white">
                  {activity.title}
                </p>
                <div className={`flex items-center space-x-1 ${getStatusColorClasses(activity.status)}`}>
                  <getStatusIcon(activity.status) className="h-4 w-4" />
                </div>
              </div>
              <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">
                {activity.description}
              </p>
              <div className="flex items-center space-x-4 mt-2">
                <p className="text-xs text-gray-500 dark:text-gray-400">
                  by {activity.user}
                </p>
                <p className="text-xs text-gray-500 dark:text-gray-400">
                  {format(new Date(activity.timestamp), 'MMM dd, yyyy HH:mm')}
                </p>
              </div>
            </div>
          </div>
        ))}
      </div>

      {activities?.length === 0 && (
        <div className="text-center py-8">
          <ClockIcon className="h-12 w-12 text-gray-400 mx-auto mb-3" />
          <p className="text-gray-500 dark:text-gray-400">
            No recent activities to display.
          </p>
        </div>
      )}
    </div>
  )
}
