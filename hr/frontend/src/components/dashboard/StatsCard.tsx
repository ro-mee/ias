'use client'

import { ArrowUpIcon, ArrowDownIcon } from '@heroicons/react/24/solid'

interface StatCardProps {
  stat: {
    name: string
    value: number | string
    unit?: string
    icon: React.ComponentType<any>
    color: 'blue' | 'green' | 'yellow' | 'purple' | 'red'
    change?: string
  }
  isLoading?: boolean
}

export default function StatsCard({ stat, isLoading = false }: StatCardProps) {
  const getColorClasses = (color: string) => {
    const colorMap = {
      blue: 'bg-blue-500',
      green: 'bg-green-500',
      yellow: 'bg-yellow-500',
      purple: 'bg-purple-500',
      red: 'bg-red-500',
    }
    return colorMap[color as keyof typeof colorMap] || 'bg-gray-500'
  }

  const getBgColorClasses = (color: string) => {
    const colorMap = {
      blue: 'bg-blue-50 dark:bg-blue-900/20',
      green: 'bg-green-50 dark:bg-green-900/20',
      yellow: 'bg-yellow-50 dark:bg-yellow-900/20',
      purple: 'bg-purple-50 dark:bg-purple-900/20',
      red: 'bg-red-50 dark:bg-red-900/20',
    }
    return colorMap[color as keyof typeof colorMap] || 'bg-gray-50 dark:bg-gray-900/20'
  }

  const getTextColorClasses = (color: string) => {
    const colorMap = {
      blue: 'text-blue-600 dark:text-blue-400',
      green: 'text-green-600 dark:text-green-400',
      yellow: 'text-yellow-600 dark:text-yellow-400',
      purple: 'text-purple-600 dark:text-purple-400',
      red: 'text-red-600 dark:text-red-400',
    }
    return colorMap[color as keyof typeof colorMap] || 'text-gray-600 dark:text-gray-400'
  }

  const isPositive = stat.change?.startsWith('+')
  const isNegative = stat.change?.startsWith('-')

  if (isLoading) {
    return (
      <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6 animate-pulse">
        <div className="flex items-center">
          <div className="flex-shrink-0 bg-gray-200 dark:bg-gray-700 rounded-lg p-3">
            <div className="h-6 w-6 bg-gray-300 dark:bg-gray-600 rounded"></div>
          </div>
          <div className="ml-5 flex-1">
            <div className="h-4 bg-gray-200 dark:bg-gray-700 rounded w-3/4 mb-2"></div>
            <div className="h-3 bg-gray-200 dark:bg-gray-700 rounded w-1/2"></div>
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6 hover:shadow-md transition-shadow duration-200">
      <div className="flex items-center">
        <div className={`flex-shrink-0 ${getBgColorClasses(stat.color)} rounded-lg p-3`}>
          <stat.icon className={`h-6 w-6 ${getTextColorClasses(stat.color)}`} />
        </div>
        <div className="ml-5 flex-1">
          <p className="text-sm font-medium text-gray-600 dark:text-gray-400">
            {stat.name}
          </p>
          <div className="flex items-baseline">
            <p className="text-2xl font-semibold text-gray-900 dark:text-white">
              {typeof stat.value === 'number' ? stat.value.toLocaleString() : stat.value}
              {stat.unit && (
                <span className="ml-1 text-sm font-medium text-gray-500 dark:text-gray-400">
                  {stat.unit}
                </span>
              )}
            </p>
          </div>
          {stat.change && (
            <div className="flex items-center mt-2">
              {isPositive && (
                <ArrowUpIcon className="h-4 w-4 text-green-500 mr-1" />
              )}
              {isNegative && (
                <ArrowDownIcon className="h-4 w-4 text-red-500 mr-1" />
              )}
              <p
                className={`text-sm font-medium ${
                  isPositive
                    ? 'text-green-600 dark:text-green-400'
                    : isNegative
                    ? 'text-red-600 dark:text-red-400'
                    : 'text-gray-600 dark:text-gray-400'
                }`}
              >
                {stat.change}
              </p>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
