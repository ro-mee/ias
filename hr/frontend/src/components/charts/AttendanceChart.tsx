'use client'

import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, Legend } from 'recharts'

interface AttendanceData {
  date: string
  present: number
  absent: number
  late: number
  total: number
}

export default function AttendanceChart() {
  // Mock data for attendance
  const data: AttendanceData[] = [
    { date: 'Mon', present: 45, absent: 2, late: 3, total: 50 },
    { date: 'Tue', present: 47, absent: 1, late: 2, total: 50 },
    { date: 'Wed', present: 46, absent: 2, late: 2, total: 50 },
    { date: 'Thu', present: 48, absent: 1, late: 1, total: 50 },
    { date: 'Fri', present: 44, absent: 3, late: 3, total: 50 },
  ]

  const CustomTooltip = ({ active, payload, label }: any) => {
    if (active && payload && payload.length) {
      return (
        <div className="bg-white dark:bg-gray-800 p-3 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700">
          <p className="text-sm font-medium text-gray-900 dark:text-white mb-2">
            {label}
          </p>
          {payload.map((entry: any, index: number) => (
            <div key={index} className="flex items-center space-x-2 text-sm">
              <div className={`w-3 h-3 rounded-full ${
                entry.dataKey === 'present' ? 'bg-green-500' :
                entry.dataKey === 'absent' ? 'bg-red-500' :
                entry.dataKey === 'late' ? 'bg-yellow-500' : 'bg-gray-500'
              }`}></div>
              <span className="text-gray-700 dark:text-gray-300">
                {entry.name}: {entry.value}
              </span>
            </div>
          ))}
        </div>
      )
    }
    return null
  }

  return (
    <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
      <h3 className="text-lg font-medium text-gray-900 dark:text-white mb-4">
        Weekly Attendance Overview
      </h3>
      
      <ResponsiveContainer width="100%" height={300}>
        <BarChart data={data} margin={{ top: 20, right: 30, left: 20, bottom: 5 }}>
          <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" />
          <XAxis 
            dataKey="date" 
            tick={{ fill: '#6b7280' }}
            tickLine={{ stroke: '#e5e7eb' }}
          />
          <YAxis 
            tick={{ fill: '#6b7280' }}
            tickLine={{ stroke: '#e5e7eb' }}
          />
          <Tooltip content={<CustomTooltip />} />
          <Legend 
            formatter={(value, name) => (
              <span className="text-sm text-gray-700 dark:text-gray-300">
                {name}: {value}
              </span>
            )}
          />
          <Bar dataKey="present" stackId="a" fill="#10b981" name="Present" />
          <Bar dataKey="late" stackId="a" fill="#f59e0b" name="Late" />
          <Bar dataKey="absent" stackId="a" fill="#ef4444" name="Absent" />
        </BarChart>
      </ResponsiveContainer>

      {/* Summary Stats */}
      <div className="grid grid-cols-4 gap-4 mt-6">
        <div className="text-center">
          <div className="flex items-center justify-center space-x-2 mb-1">
            <div className="w-3 h-3 bg-green-500 rounded-full"></div>
            <span className="text-xs text-gray-600 dark:text-gray-400">Present</span>
          </div>
          <p className="text-lg font-bold text-gray-900 dark:text-white">
            {data.reduce((sum, item) => sum + item.present, 0)}
          </p>
        </div>
        <div className="text-center">
          <div className="flex items-center justify-center space-x-2 mb-1">
            <div className="w-3 h-3 bg-yellow-500 rounded-full"></div>
            <span className="text-xs text-gray-600 dark:text-gray-400">Late</span>
          </div>
          <p className="text-lg font-bold text-gray-900 dark:text-white">
            {data.reduce((sum, item) => sum + item.late, 0)}
          </p>
        </div>
        <div className="text-center">
          <div className="flex items-center justify-center space-x-2 mb-1">
            <div className="w-3 h-3 bg-red-500 rounded-full"></div>
            <span className="text-xs text-gray-600 dark:text-gray-400">Absent</span>
          </div>
          <p className="text-lg font-bold text-gray-900 dark:text-white">
            {data.reduce((sum, item) => sum + item.absent, 0)}
          </p>
        </div>
        <div className="text-center">
          <div className="flex items-center justify-center space-x-2 mb-1">
            <div className="w-3 h-3 bg-blue-500 rounded-full"></div>
            <span className="text-xs text-gray-600 dark:text-gray-400">Total</span>
          </div>
          <p className="text-lg font-bold text-gray-900 dark:text-white">
            {data.reduce((sum, item) => sum + item.total, 0)}
          </p>
        </div>
      </div>
    </div>
  )
}
