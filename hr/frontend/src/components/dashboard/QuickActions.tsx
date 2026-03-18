'use client'

import {
  UserGroupIcon,
  CalendarIcon,
  DocumentTextIcon,
  CurrencyDollarIcon,
  AcademicCapIcon,
  BuildingOfficeIcon,
  ChartBarIcon,
  PlusIcon,
} from '@heroicons/react/24/outline'
import Link from 'next/link'

interface QuickActionsProps {
  userRole?: string
}

export default function QuickActions({ userRole }: QuickActionsProps) {
  const getQuickActions = () => {
    const actions = []

    switch (userRole) {
      case 'employee':
        actions.push(
          {
            name: 'Request Leave',
            description: 'Submit a new leave request',
            icon: DocumentTextIcon,
            href: '/leaves/new',
            color: 'blue',
          },
          {
            name: 'View Attendance',
            description: 'Check your attendance records',
            icon: CalendarIcon,
            href: '/attendance/my-records',
            color: 'green',
          },
          {
            name: 'Browse Training',
            description: 'Find available training programs',
            icon: AcademicCapIcon,
            href: '/training',
            color: 'purple',
          }
        )
        break

      case 'hr_specialist':
        actions.push(
          {
            name: 'Add Employee',
            description: 'Register a new employee',
            icon: UserGroupIcon,
            href: '/employees/new',
            color: 'blue',
          },
          {
            name: 'Approve Leave',
            description: 'Review pending leave requests',
            icon: DocumentTextIcon,
            href: '/leaves?status=pending',
            color: 'yellow',
          },
          {
            name: 'Upload Document',
            description: 'Add new company documents',
            icon: DocumentTextIcon,
            href: '/documents/new',
            color: 'green',
          }
        )
        break

      case 'department_manager':
        actions.push(
          {
            name: 'Team Attendance',
            description: 'Review team attendance',
            icon: CalendarIcon,
            href: '/attendance/team',
            color: 'green',
          },
          {
            name: 'Approve Leave',
            description: 'Review team leave requests',
            icon: DocumentTextIcon,
            href: '/leaves?status=pending',
            color: 'yellow',
          },
          {
            name: 'Performance Reviews',
            description: 'Conduct team reviews',
            icon: ChartBarIcon,
            href: '/performance/reviews',
            color: 'purple',
          }
        )
        break

      case 'finance_manager':
        actions.push(
          {
            name: 'Generate Payroll',
            description: 'Process monthly payroll',
            icon: CurrencyDollarIcon,
            href: '/payroll/generate',
            color: 'green',
          },
          {
            name: 'Payroll Reports',
            description: 'View financial reports',
            icon: ChartBarIcon,
            href: '/reports/payroll',
            color: 'blue',
          }
        )
        break

      case 'recruitment_officer':
        actions.push(
          {
            name: 'Post Job',
            description: 'Create new job posting',
            icon: BuildingOfficeIcon,
            href: '/recruitment/jobs/new',
            color: 'blue',
          },
          {
            name: 'Review Applicants',
            description: 'Evaluate job candidates',
            icon: UserGroupIcon,
            href: '/recruitment/applicants',
            color: 'green',
          }
        )
        break

      case 'hr_director':
      case 'super_admin':
        actions.push(
          {
            name: 'Add Employee',
            description: 'Register new employee',
            icon: UserGroupIcon,
            href: '/employees/new',
            color: 'blue',
          },
          {
            name: 'Generate Payroll',
            description: 'Process company payroll',
            icon: CurrencyDollarIcon,
            href: '/payroll/generate',
            color: 'green',
          },
          {
            name: 'Create Job Posting',
            description: 'Post new job opportunities',
            icon: BuildingOfficeIcon,
            href: '/recruitment/jobs/new',
            color: 'purple',
          },
          {
            name: 'System Reports',
            description: 'View analytics dashboard',
            icon: ChartBarIcon,
            href: '/reports',
            color: 'yellow',
          }
        )
        break
    }

    return actions
  }

  const quickActions = getQuickActions()

  const getColorClasses = (color: string) => {
    const colorMap = {
      blue: 'bg-blue-50 dark:bg-blue-900/20 text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-900/30',
      green: 'bg-green-50 dark:bg-green-900/20 text-green-600 dark:text-green-400 hover:bg-green-100 dark:hover:bg-green-900/30',
      yellow: 'bg-yellow-50 dark:bg-yellow-900/20 text-yellow-600 dark:text-yellow-400 hover:bg-yellow-100 dark:hover:bg-yellow-900/30',
      purple: 'bg-purple-50 dark:bg-purple-900/20 text-purple-600 dark:text-purple-400 hover:bg-purple-100 dark:hover:bg-purple-900/30',
    }
    return colorMap[color as keyof typeof colorMap] || 'bg-gray-50 dark:bg-gray-900/20 text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-900/30'
  }

  return (
    <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
      <h3 className="text-lg font-medium text-gray-900 dark:text-white mb-4">
        Quick Actions
      </h3>
      
      {quickActions.length > 0 ? (
        <div className="space-y-3">
          {quickActions.map((action, index) => (
            <Link
              key={index}
              href={action.href}
              className={`flex items-center p-3 rounded-lg border border-gray-200 dark:border-gray-700 transition-colors ${getColorClasses(action.color)}`}
            >
              <div className={`flex-shrink-0 rounded-md p-2 ${getColorClasses(action.color)}`}>
                <action.icon className="h-5 w-5" />
              </div>
              <div className="ml-4 flex-1">
                <p className="text-sm font-medium text-gray-900 dark:text-white">
                  {action.name}
                </p>
                <p className="text-xs text-gray-500 dark:text-gray-400">
                  {action.description}
                </p>
              </div>
              <PlusIcon className="h-5 w-5 text-gray-400" />
            </Link>
          ))}
        </div>
      ) : (
        <div className="text-center py-8">
          <p className="text-gray-500 dark:text-gray-400">
            No quick actions available for your role.
          </p>
        </div>
      )}
    </div>
  )
}
