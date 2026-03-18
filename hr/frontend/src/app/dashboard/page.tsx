'use client'

import { useQuery } from 'react-query'
import { useAuth } from '@/contexts/AuthContext'
import { useTheme } from '@/contexts/ThemeContext'
import { useNotifications } from '@/contexts/NotificationContext'
import { apiClient } from '@/lib/api'
import {
  UserGroupIcon,
  BuildingOfficeIcon,
  CurrencyDollarIcon,
  CalendarIcon,
  DocumentTextIcon,
  AcademicCapIcon,
  ChartBarIcon,
  BellIcon,
  Cog6ToothIcon,
  ArrowRightOnRectangleIcon,
  SunIcon,
  MoonIcon,
  ComputerDesktopIcon,
} from '@heroicons/react/24/outline'
import {
  UserGroupIcon as UserGroupSolidIcon,
  BuildingOfficeIcon as BuildingOfficeSolidIcon,
} from '@heroicons/react/24/solid'
import Link from 'next/link'
import { useState } from 'react'

// Dashboard components
import StatsCard from '@/components/dashboard/StatsCard'
import RecentActivities from '@/components/dashboard/RecentActivities'
import QuickActions from '@/components/dashboard/QuickActions'
import NotificationCenter from '@/components/dashboard/NotificationCenter'
import LeaveBalanceChart from '@/components/charts/LeaveBalanceChart'
import AttendanceChart from '@/components/charts/AttendanceChart'

export default function DashboardPage() {
  const { user, logout } = useAuth()
  const { theme, setTheme, toggleTheme } = useTheme()
  const { notifications, unreadCount, markAsRead, deleteNotification } = useNotifications()
  const [sidebarOpen, setSidebarOpen] = useState(false)

  // Fetch dashboard data
  const { data: dashboardData, isLoading } = useQuery(
    'dashboard',
    () => apiClient.reports.dashboard(),
    {
      staleTime: 5 * 60 * 1000, // 5 minutes
    }
  )

  // Role-based navigation items
  const getNavigationItems = () => {
    const baseItems = [
      {
        name: 'Dashboard',
        href: '/dashboard',
        icon: ChartBarIcon,
        current: true,
      },
      {
        name: 'Profile',
        href: '/profile',
        icon: UserGroupIcon,
        current: false,
      },
    ]

    const roleBasedItems = []

    switch (user?.role) {
      case 'employee':
        roleBasedItems.push(
          {
            name: 'Attendance',
            href: '/attendance',
            icon: CalendarIcon,
            current: false,
          },
          {
            name: 'Leaves',
            href: '/leaves',
            icon: DocumentTextIcon,
            current: false,
          },
          {
            name: 'Training',
            href: '/training',
            icon: AcademicCapIcon,
            current: false,
          }
        )
        break

      case 'hr_specialist':
        roleBasedItems.push(
          {
            name: 'Employees',
            href: '/employees',
            icon: UserGroupIcon,
            current: false,
          },
          {
            name: 'Attendance',
            href: '/attendance',
            icon: CalendarIcon,
            current: false,
          },
          {
            name: 'Leaves',
            href: '/leaves',
            icon: DocumentTextIcon,
            current: false,
          },
          {
            name: 'Documents',
            href: '/documents',
            icon: DocumentTextIcon,
            current: false,
          }
        )
        break

      case 'department_manager':
        roleBasedItems.push(
          {
            name: 'Employees',
            href: '/employees',
            icon: UserGroupIcon,
            current: false,
          },
          {
            name: 'Attendance',
            href: '/attendance',
            icon: CalendarIcon,
            current: false,
          },
          {
            name: 'Leaves',
            href: '/leaves',
            icon: DocumentTextIcon,
            current: false,
          },
          {
            name: 'Performance',
            href: '/performance',
            icon: ChartBarIcon,
            current: false,
          }
        )
        break

      case 'finance_manager':
        roleBasedItems.push(
          {
            name: 'Payroll',
            href: '/payroll',
            icon: CurrencyDollarIcon,
            current: false,
          },
          {
            name: 'Reports',
            href: '/reports',
            icon: ChartBarIcon,
            current: false,
          }
        )
        break

      case 'recruitment_officer':
        roleBasedItems.push(
          {
            name: 'Recruitment',
            href: '/recruitment',
            icon: UserGroupIcon,
            current: false,
          }
        )
        break

      case 'hr_director':
      case 'super_admin':
        roleBasedItems.push(
          {
            name: 'Employees',
            href: '/employees',
            icon: UserGroupIcon,
            current: false,
          },
          {
            name: 'Attendance',
            href: '/attendance',
            icon: CalendarIcon,
            current: false,
          },
          {
            name: 'Leaves',
            href: '/leaves',
            icon: DocumentTextIcon,
            current: false,
          },
          {
            name: 'Payroll',
            href: '/payroll',
            icon: CurrencyDollarIcon,
            current: false,
          },
          {
            name: 'Recruitment',
            href: '/recruitment',
            icon: UserGroupIcon,
            current: false,
          },
          {
            name: 'Performance',
            href: '/performance',
            icon: ChartBarIcon,
            current: false,
          },
          {
            name: 'Training',
            href: '/training',
            icon: AcademicCapIcon,
            current: false,
          },
          {
            name: 'Documents',
            href: '/documents',
            icon: DocumentTextIcon,
            current: false,
          },
          {
            name: 'Reports',
            href: '/reports',
            icon: ChartBarIcon,
            current: false,
          }
        )
        if (user?.role === 'super_admin') {
          roleBasedItems.push({
            name: 'Admin',
            href: '/admin',
            icon: Cog6ToothIcon,
            current: false,
          })
        }
        break
    }

    return [...baseItems, ...roleBasedItems]
  }

  const navigationItems = getNavigationItems()

  // Get role-specific stats
  const getRoleSpecificStats = () => {
    if (!dashboardData?.data) return []

    const stats = dashboardData.data

    switch (user?.role) {
      case 'employee':
        return [
          {
            name: 'Leave Balance',
            value: stats.leave_balance || 0,
            unit: 'days',
            icon: DocumentTextIcon,
            color: 'blue',
            change: '+2 from last month',
          },
          {
            name: 'This Month Attendance',
            value: stats.monthly_attendance || 0,
            unit: 'days',
            icon: CalendarIcon,
            color: 'green',
            change: '+5% from last month',
          },
          {
            name: 'Training Hours',
            value: stats.training_hours || 0,
            unit: 'hours',
            icon: AcademicCapIcon,
            color: 'purple',
            change: '+8 hours this quarter',
          },
        ]

      case 'hr_specialist':
        return [
          {
            name: 'Total Employees',
            value: stats.total_employees || 0,
            unit: '',
            icon: UserGroupIcon,
            color: 'blue',
            change: '+12 this month',
          },
          {
            name: 'Pending Leaves',
            value: stats.pending_leaves || 0,
            unit: 'requests',
            icon: DocumentTextIcon,
            color: 'yellow',
            change: '-5 from last week',
          },
          {
            name: 'New Hires',
            value: stats.new_hires || 0,
            unit: 'this month',
            icon: UserGroupSolidIcon,
            color: 'green',
            change: '+3 from last month',
          },
        ]

      case 'department_manager':
        return [
          {
            name: 'Team Size',
            value: stats.team_size || 0,
            unit: 'members',
            icon: UserGroupIcon,
            color: 'blue',
            change: 'No change',
          },
          {
            name: 'Team Attendance',
            value: stats.team_attendance || 0,
            unit: '%',
            icon: CalendarIcon,
            color: 'green',
            change: '+2% from last month',
          },
          {
            name: 'Pending Reviews',
            value: stats.pending_reviews || 0,
            unit: 'reviews',
            icon: ChartBarIcon,
            color: 'purple',
            change: 'Due this week',
          },
        ]

      case 'finance_manager':
        return [
          {
            name: 'Monthly Payroll',
            value: stats.monthly_payroll || 0,
            unit: '$',
            icon: CurrencyDollarIcon,
            color: 'green',
            change: '+8% from last month',
          },
          {
            name: 'Payroll Processed',
            value: stats.payroll_processed || 0,
            unit: '%',
            icon: ChartBarIcon,
            color: 'blue',
            change: '95% complete',
          },
          {
            name: 'Tax Deductions',
            value: stats.tax_deductions || 0,
            unit: '$',
            icon: DocumentTextIcon,
            color: 'red',
            change: '+3% from last month',
          },
        ]

      case 'recruitment_officer':
        return [
          {
            name: 'Open Positions',
            value: stats.open_positions || 0,
            unit: 'positions',
            icon: BuildingOfficeIcon,
            color: 'blue',
            change: '+2 new roles',
          },
          {
            name: 'Active Applicants',
            value: stats.active_applicants || 0,
            unit: 'candidates',
            icon: UserGroupIcon,
            color: 'green',
            change: '+15 this week',
          },
          {
            name: 'Interviews Scheduled',
            value: stats.interviews_scheduled || 0,
            unit: 'this week',
            icon: CalendarIcon,
            color: 'purple',
            change: '3 tomorrow',
          },
        ]

      case 'hr_director':
      case 'super_admin':
        return [
          {
            name: 'Total Employees',
            value: stats.total_employees || 0,
            unit: '',
            icon: UserGroupIcon,
            color: 'blue',
            change: '+12 this month',
          },
          {
            name: 'Company Attendance',
            value: stats.company_attendance || 0,
            unit: '%',
            icon: CalendarIcon,
            color: 'green',
            change: '+3% from last month',
          },
          {
            name: 'Monthly Payroll',
            value: stats.monthly_payroll || 0,
            unit: '$',
            icon: CurrencyDollarIcon,
            color: 'purple',
            change: '+8% from last month',
          },
          {
            name: 'Open Positions',
            value: stats.open_positions || 0,
            unit: 'positions',
            icon: BuildingOfficeIcon,
            color: 'yellow',
            change: '+2 new roles',
          },
        ]

      default:
        return []
    }
  }

  const roleStats = getRoleSpecificStats()

  return (
    <div className="min-h-screen bg-gray-50 dark:bg-gray-900">
      {/* Sidebar */}
      <div className={`fixed inset-y-0 left-0 z-50 w-64 bg-white dark:bg-gray-800 shadow-lg transform transition-transform duration-300 ease-in-out ${sidebarOpen ? 'translate-x-0' : '-translate-x-full'} lg:translate-x-0`}>
        <div className="flex flex-col h-full">
          {/* Logo */}
          <div className="flex items-center justify-center h-16 px-4 border-b border-gray-200 dark:border-gray-700">
            <h1 className="text-xl font-bold text-gray-900 dark:text-white">HRMS</h1>
          </div>

          {/* Navigation */}
          <nav className="flex-1 px-4 py-6 space-y-2">
            {navigationItems.map((item) => (
              <Link
                key={item.name}
                href={item.href}
                className={`group flex items-center px-3 py-2 text-sm font-medium rounded-md transition-colors ${
                  item.current
                    ? 'bg-primary-100 text-primary-700 dark:bg-primary-900 dark:text-primary-300'
                    : 'text-gray-600 hover:text-gray-900 hover:bg-gray-50 dark:text-gray-300 dark:hover:text-white dark:hover:bg-gray-700'
                }`}
              >
                <item.icon className="mr-3 h-5 w-5" />
                {item.name}
              </Link>
            ))}
          </nav>

          {/* User Section */}
          <div className="border-t border-gray-200 dark:border-gray-700 p-4">
            <div className="flex items-center">
              <div className="flex-1">
                <p className="text-sm font-medium text-gray-900 dark:text-white">
                  {user?.employee?.full_name || user?.email}
                </p>
                <p className="text-xs text-gray-500 dark:text-gray-400">
                  {user?.employee?.position_title || user?.role}
                </p>
              </div>
              <button
                onClick={logout}
                className="ml-3 p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
              >
                <ArrowRightOnRectangleIcon className="h-5 w-5" />
              </button>
            </div>
          </div>
        </div>
      </div>

      {/* Main Content */}
      <div className="lg:pl-64">
        {/* Top Header */}
        <header className="bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
          <div className="flex items-center justify-between px-4 py-3">
            <div className="flex items-center">
              <button
                onClick={() => setSidebarOpen(!sidebarOpen)}
                className="lg:hidden p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
              >
                <BuildingOfficeIcon className="h-6 w-6" />
              </button>
              <h2 className="ml-4 text-lg font-semibold text-gray-900 dark:text-white">
                Dashboard
              </h2>
            </div>

            <div className="flex items-center space-x-4">
              {/* Theme Toggle */}
              <div className="relative">
                <button
                  onClick={toggleTheme}
                  className="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                >
                  {theme === 'dark' ? (
                    <SunIcon className="h-5 w-5" />
                  ) : (
                    <MoonIcon className="h-5 w-5" />
                  )}
                </button>
              </div>

              {/* Notifications */}
              <div className="relative">
                <button className="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                  <BellIcon className="h-5 w-5" />
                  {unreadCount > 0 && (
                    <span className="absolute top-1 right-1 h-4 w-4 bg-red-500 text-white text-xs rounded-full flex items-center justify-center">
                      {unreadCount > 99 ? '99+' : unreadCount}
                    </span>
                  )}
                </button>
              </div>
            </div>
          </div>
        </header>

        {/* Dashboard Content */}
        <main className="p-6">
          <div className="max-w-7xl mx-auto">
            {/* Welcome Message */}
            <div className="mb-8">
              <h1 className="text-2xl font-bold text-gray-900 dark:text-white">
                Welcome back, {user?.employee?.first_name || user?.email}!
              </h1>
              <p className="mt-1 text-gray-600 dark:text-gray-400">
                Here's what's happening with your HRMS today.
              </p>
            </div>

            {/* Stats Grid */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-8">
              {roleStats.map((stat, index) => (
                <StatsCard key={index} stat={stat} isLoading={isLoading} />
              ))}
            </div>

            {/* Charts and Activities */}
            <div className="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
              {/* Leave Balance Chart */}
              {(user?.role === 'employee' || user?.role === 'hr_specialist' || user?.role === 'hr_director' || user?.role === 'super_admin') && (
                <div className="lg:col-span-1 xl:col-span-2">
                  <LeaveBalanceChart />
                </div>
              )}

              {/* Attendance Chart */}
              {(user?.role === 'department_manager' || user?.role === 'hr_director' || user?.role === 'super_admin') && (
                <div className="lg:col-span-1 xl:col-span-2">
                  <AttendanceChart />
                </div>
              )}

              {/* Quick Actions */}
              <div className="lg:col-span-1">
                <QuickActions userRole={user?.role} />
              </div>

              {/* Recent Activities */}
              <div className="lg:col-span-2 xl:col-span-3">
                <RecentActivities />
              </div>
            </div>
          </div>
        </main>
      </div>
    </div>
  )
}
