import type { Metadata } from 'next'
import { Inter } from 'next/font/google'
import './globals.css'
import { Providers } from './providers'
import { Toaster } from 'react-hot-toast'

const inter = Inter({ subsets: ['latin'] })

export const metadata: Metadata = {
  title: {
    default: 'HRMS - Human Resource Management System',
    template: '%s | HRMS'
  },
  description: 'Enterprise-grade Human Resource Management System with comprehensive modules for employee management, attendance, payroll, recruitment, and more.',
  keywords: ['HRMS', 'Human Resources', 'Employee Management', 'Payroll', 'Attendance', 'Recruitment'],
  authors: [{ name: 'HRMS Team' }],
  creator: 'HRMS Team',
  publisher: 'HRMS',
  formatDetection: {
    email: false,
    address: false,
    telephone: false,
  },
  metadataBase: new URL(process.env.NEXT_PUBLIC_APP_URL || 'http://localhost:3000'),
  openGraph: {
    type: 'website',
    locale: 'en_US',
    url: '/',
    title: 'HRMS - Human Resource Management System',
    description: 'Enterprise-grade Human Resource Management System',
    siteName: 'HRMS',
  },
  twitter: {
    card: 'summary_large_image',
    title: 'HRMS - Human Resource Management System',
    description: 'Enterprise-grade Human Resource Management System',
  },
  robots: {
    index: false,
    follow: false,
    googleBot: {
      index: false,
      follow: false,
    },
  },
  viewport: {
    width: 'device-width',
    initialScale: 1,
    maximumScale: 1,
  },
}

export default function RootLayout({
  children,
}: {
  children: React.ReactNode
}) {
  return (
    <html lang="en" suppressHydrationWarning>
      <body className={inter.className}>
        <Providers>
          {children}
          <Toaster
            position="top-right"
            toastOptions={{
              duration: 4000,
              style: {
                background: '#363636',
                color: '#fff',
              },
              success: {
                duration: 3000,
                iconTheme: {
                  primary: '#22c55e',
                  secondary: '#fff',
                },
              },
              error: {
                duration: 5000,
                iconTheme: {
                  primary: '#ef4444',
                  secondary: '#fff',
                },
              },
            }}
          />
        </Providers>
      </body>
    </html>
  )
}
