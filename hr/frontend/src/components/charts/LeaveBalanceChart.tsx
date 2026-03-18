'use client'

import { PieChart, Pie, Cell, ResponsiveContainer, Legend, Tooltip } from 'recharts'

interface LeaveData {
  name: string
  value: number
  color: string
}

export default function LeaveBalanceChart() {
  // Mock data for leave balances
  const data: LeaveData[] = [
    { name: 'Annual Leave', value: 15, color: '#3b82f6' },
    { name: 'Sick Leave', value: 8, color: '#10b981' },
    { name: 'Maternity Leave', value: 0, color: '#f59e0b' },
    { name: 'Used', value: 12, color: '#ef4444' },
  ]

  const RADIAN = Math.PI / 180
  const renderCustomizedLabel = ({
    cx,
    cy,
    midAngle,
    innerRadius,
    outerRadius,
    value,
    index,
  }: any) => {
    const RADIAN = Math.PI / 180
    const radius = innerRadius + (outerRadius - innerRadius) * 0.5
    const x = cx + radius * Math.cos(-midAngle * RADIAN)
    const y = cy + radius * Math.sin(-midAngle * RADIAN)

    if (value === 0) return null

    return (
      <text
        x={x}
        y={y}
        fill="white"
        textAnchor={x > cx ? 'start' : 'end'}
        dominantBaseline="central"
        className="text-xs font-medium"
      >
        {value}
      </text>
    )
  }

  const CustomTooltip = ({ active, payload }: any) => {
    if (active && payload && payload.length) {
      return (
        <div className="bg-white dark:bg-gray-800 p-3 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700">
          <p className="text-sm font-medium text-gray-900 dark:text-white">
            {payload[0].name}
          </p>
          <p className="text-lg font-bold text-gray-900 dark:text-white">
            {payload[0].value} days
          </p>
        </div>
      )
    }
    return null
  }

  return (
    <div className="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
      <h3 className="text-lg font-medium text-gray-900 dark:text-white mb-4">
        Leave Balance Overview
      </h3>
      
      <ResponsiveContainer width="100%" height={300}>
        <PieChart>
          <Pie
            data={data}
            cx="50%"
            cy="50%"
            labelLine={false}
            label={renderCustomizedLabel}
            outerRadius={100}
            innerRadius={60}
            fill="#8884d8"
            dataKey="value"
          >
            {data.map((entry, index) => (
              <Cell key={`cell-${index}`} fill={entry.color} />
            ))}
          </Pie>
          <Tooltip content={<CustomTooltip />} />
          <Legend
            verticalAlign="middle"
            align="right"
            layout="vertical"
            formatter={(value, name) => (
              <span className="text-sm text-gray-700 dark:text-gray-300">
                {name}: {value} days
              </span>
            )}
          />
        </PieChart>
      </ResponsiveContainer>

      {/* Summary Stats */}
      <div className="grid grid-cols-2 gap-4 mt-6">
        <div className="text-center">
          <p className="text-sm text-gray-600 dark:text-gray-400">Total Balance</p>
          <p className="text-xl font-bold text-gray-900 dark:text-white">
            {data.reduce((sum, item) => sum + item.value, 0)} days
          </p>
        </div>
        <div className="text-center">
          <p className="text-sm text-gray-600 dark:text-gray-400">Available Types</p>
          <p className="text-xl font-bold text-gray-900 dark:text-white">
            {data.filter(item => item.value > 0 && item.name !== 'Used').length}
          </p>
        </div>
      </div>
    </div>
  )
}
