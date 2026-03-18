// Cookie utilities for the HRMS frontend

export const setCookie = (
  name: string,
  value: string,
  days: number = 1,
  secure: boolean = process.env.NODE_ENV === 'production'
): void => {
  if (typeof window === 'undefined') return

  const date = new Date()
  date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000)
  const expires = `expires=${date.toUTCString()}`
  
  const secureFlag = secure ? '; Secure' : ''
  const sameSiteFlag = '; SameSite=Strict'
  
  document.cookie = `${name}=${value}; ${expires}; path=/${secureFlag}${sameSiteFlag}`
}

export const getCookie = (name: string): string | null => {
  if (typeof window === 'undefined') return null

  const nameEQ = `${name}=`
  const ca = document.cookie.split(';')
  
  for (let i = 0; i < ca.length; i++) {
    let c = ca[i]
    while (c.charAt(0) === ' ') {
      c = c.substring(1, c.length)
    }
    if (c.indexOf(nameEQ) === 0) {
      return c.substring(nameEQ.length, c.length)
    }
  }
  
  return null
}

export const deleteCookie = (name: string): void => {
  if (typeof window === 'undefined') return

  document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/; SameSite=Strict`
}

export const getAllCookies = (): Record<string, string> => {
  if (typeof window === 'undefined') return {}

  const cookies: Record<string, string> = {}
  const ca = document.cookie.split(';')
  
  for (let i = 0; i < ca.length; i++) {
    let c = ca[i]
    while (c.charAt(0) === ' ') {
      c = c.substring(1, c.length)
    }
    
    const [name, value] = c.split('=')
    if (name && value) {
      cookies[name.trim()] = value
    }
  }
  
  return cookies
}

export const cookieExists = (name: string): boolean => {
  return getCookie(name) !== null
}

// Cookie constants
export const COOKIE_NAMES = {
  ACCESS_TOKEN: 'access_token',
  REFRESH_TOKEN: 'refresh_token',
  USER_PREFERENCES: 'user_preferences',
  THEME: 'theme',
  LANGUAGE: 'language',
} as const
