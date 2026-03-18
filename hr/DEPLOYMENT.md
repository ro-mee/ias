# HRMS Deployment Guide

## 🚀 Production Deployment

This guide covers deploying the Enterprise Human Resource Management System to production environments.

## 📋 Prerequisites

### System Requirements
- **PHP**: 8.2 or higher
- **MySQL**: 8.0 or higher
- **Node.js**: 18.0 or higher
- **Nginx**: 1.18 or higher (recommended)
- **SSL Certificate**: For HTTPS
- **Domain**: Configured domain name

### Server Configuration
- **RAM**: Minimum 4GB, recommended 8GB+
- **Storage**: Minimum 50GB SSD
- **CPU**: 2+ cores recommended
- **Network**: Stable internet connection

## 🗂️ Project Structure

```
hrms/
├── backend/                    # PHP Backend
│   ├── app/                 # Application code
│   ├── config/              # Configuration files
│   ├── public/              # Web root
│   └── logs/               # Application logs
├── frontend/                  # Next.js Frontend
│   ├── src/                # Source code
│   ├── public/              # Static assets
│   ├── .next/              # Build output
│   └── node_modules/       # Dependencies
├── database/                  # Database files
├── docs/                      # Documentation
└── docker/                    # Docker configuration
```

## 🔧 Environment Configuration

### Backend Environment Variables
Create `.env` file in backend root:

```bash
# Database Configuration
DB_HOST=localhost
DB_NAME=hrms_prod
DB_USER=hrms_user
DB_PASSWORD=your_secure_password
DB_CHARSET=utf8mb4

# Application Configuration
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

# Security Configuration
JWT_SECRET_KEY=your-super-secret-jwt-key-256-chars
JWT_ALGORITHM=HS256
JWT_EXPIRE_TIME=3600
JWT_REFRESH_EXPIRE_TIME=604800

# Email Configuration
EMAIL_FROM_NAME=HRMS
EMAIL_FROM_ADDRESS=noreply@yourdomain.com
SMTP_HOST=smtp.yourdomain.com
SMTP_PORT=587
SMTP_USERNAME=your_email@yourdomain.com
SMTP_PASSWORD=your_email_password
SMTP_ENCRYPTION=tls

# File Upload Configuration
MAX_FILE_SIZE=10485760
UPLOAD_PATH=/var/www/hrms/uploads

# Security Settings
FORCE_HTTPS=true
RATE_LIMIT_ENABLED=true
CSRF_PROTECTION=true
```

### Frontend Environment Variables
Create `.env.local` file in frontend root:

```bash
# API Configuration
NEXT_PUBLIC_API_URL=https://yourdomain.com/api
NEXT_PUBLIC_APP_URL=https://yourdomain.com

# Analytics (Optional)
NEXT_PUBLIC_ANALYTICS_ID=GA_MEASUREMENT_ID

# Feature Flags
NEXT_PUBLIC_ENABLE_ANALYTICS=true
NEXT_PUBLIC_ENABLE_SENTRY=false
```

## 🗄️ Database Setup

### 1. Create Database
```sql
CREATE DATABASE hrms_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'hrms_user'@'localhost' IDENTIFIED BY 'your_secure_password';
GRANT ALL PRIVILEGES ON hrms_prod.* TO 'hrms_user'@'localhost';
FLUSH PRIVILEGES;
```

### 2. Import Schema
```bash
mysql -u hrms_user -p hrms_prod < database/schema.sql
```

### 3. Create Backup User (Optional)
```sql
CREATE USER 'hrms_backup'@'localhost' IDENTIFIED BY 'backup_password';
GRANT SELECT, LOCK TABLES, SHOW VIEW ON hrms_prod.* TO 'hrms_backup'@'localhost';
FLUSH PRIVILEGES;
```

## 🌐 Web Server Configuration

### Nginx Configuration
Create `/etc/nginx/sites-available/hrms`:

```nginx
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name yourdomain.com www.yourdomain.com;
    
    # SSL Configuration
    ssl_certificate /etc/ssl/certs/yourdomain.com.crt;
    ssl_certificate_key /etc/ssl/private/yourdomain.com.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_prefer_server_ciphers on;
    
    # Security Headers
    add_header X-Frame-Options DENY;
    add_header X-Content-Type-Options nosniff;
    add_header X-XSS-Protection "1; mode=block";
    add_header Referrer-Policy "strict-origin-when-cross-origin";
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    
    # Root Directory
    root /var/www/hrms;
    index index.php index.html;
    
    # Frontend (Next.js)
    location / {
        try_files $uri $uri/ /index.html?$args;
        
        # Next.js static files
        location /_next/static/ {
            alias /var/www/hrms/frontend/.next/static/;
            expires 1y;
            add_header Cache-Control "public, immutable";
        }
        
        # API Routes
        location /api/ {
            proxy_pass http://localhost:3000;
            proxy_http_version 1.1;
            proxy_set_header Upgrade $http_upgrade;
            proxy_set_header Connection 'upgrade';
            proxy_set_header Host $host;
            proxy_set_header X-Real-IP $remote_addr;
            proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
            proxy_set_header X-Forwarded-Proto $scheme;
            proxy_cache_bypass $http_upgrade;
        }
    }
    
    # Backend (PHP)
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
        
        # Security
        fastcgi_param HTTPS on;
        fastcgi_param SERVER_PORT 443;
    }
    
    # Static Assets
    location ~* \.(jpg|jpeg|png|gif|ico|css|js|svg|woff|woff2)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }
    
    # Security
    location ~ /\. {
        deny all;
    }
    
    # Logging
    access_log /var/log/nginx/hrms_access.log;
    error_log /var/log/nginx/hrms_error.log;
}

# HTTP to HTTPS Redirect
server {
    listen 80;
    server_name yourdomain.com www.yourdomain.com;
    return 301 https://$server_name$request_uri;
}
```

### PHP-FPM Configuration
Update `/etc/php/8.2/fpm/pool.d/hrms.conf`:

```ini
[hrms]
user = www-data
group = www-data
listen = /var/run/php/php8.2-fpm.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 50
pm.start_servers = 5
pm.min_spare_servers = 5
pm.max_spare_servers = 35
pm.max_requests = 500
request_terminate_timeout = 300
request_slowlog_timeout = 30
slowlog = /var/log/php/php-slow.log
```

## 🐳 Docker Deployment

### Docker Compose
Create `docker-compose.prod.yml`:

```yaml
version: '3.8'

services:
  # Backend (PHP)
  hrms-backend:
    build:
      context: ./backend
      dockerfile: Dockerfile.prod
    container_name: hrms-backend
    restart: unless-stopped
    environment:
      - DB_HOST=hrms-db
      - DB_NAME=hrms_prod
      - DB_USER=hrms_user
      - DB_PASSWORD=${DB_PASSWORD}
      - APP_ENV=production
    volumes:
      - ./backend/uploads:/var/www/html/uploads
      - ./backend/logs:/var/log/html
    depends_on:
      - hrms-db
    networks:
      - hrms-network

  # Frontend (Next.js)
  hrms-frontend:
    build:
      context: ./frontend
      dockerfile: Dockerfile.prod
    container_name: hrms-frontend
    restart: unless-stopped
    environment:
      - NEXT_PUBLIC_API_URL=https://yourdomain.com/api
    depends_on:
      - hrms-backend
    networks:
      - hrms-network

  # Database (MySQL)
  hrms-db:
    image: mysql:8.0
    container_name: hrms-db
    restart: unless-stopped
    environment:
      MYSQL_ROOT_PASSWORD: ${MYSQL_ROOT_PASSWORD}
      MYSQL_DATABASE: hrms_prod
      MYSQL_USER: hrms_user
      MYSQL_PASSWORD: ${DB_PASSWORD}
    volumes:
      - hrms-data:/var/lib/mysql
      - ./database/schema.sql:/docker-entrypoint-initdb.d/schema.sql
    networks:
      - hrms-network

  # Nginx
  hrms-nginx:
    image: nginx:alpine
    container_name: hrms-nginx
    restart: unless-stopped
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./nginx/nginx.conf:/etc/nginx/conf.d/default.conf
      - ./ssl:/etc/ssl/certs
      - hrms-uploads:/var/www/html/uploads
    depends_on:
      - hrms-backend
      - hrms-frontend
    networks:
      - hrms-network

volumes:
  hrms-data:
  hrms-uploads:

networks:
  hrms-network:
    driver: bridge
```

### Production Dockerfiles

#### Backend Dockerfile
`backend/Dockerfile.prod`:

```dockerfile
FROM php:8.2-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    git \
    unzip \
    libzip-dev \
    zip \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    libxml2-dev

# Install PHP extensions
RUN docker-php-ext-install \
    pdo_mysql \
    mysqli \
    zip \
    gd \
    xml \
    mbstring \
    curl \
    bcmath \
    intl \
    opcache

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Install dependencies
RUN composer install --no-dev --optimize-autoloader

# Set permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Copy Nginx configuration
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf

# Copy Supervisor configuration
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Expose port
EXPOSE 9000

# Start services
CMD ["supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
```

#### Frontend Dockerfile
`frontend/Dockerfile.prod`:

```dockerfile
FROM node:18-alpine AS builder

WORKDIR /app

# Copy package files
COPY package*.json ./
RUN npm ci --only=production

# Copy source code
COPY . .

# Build application
RUN npm run build

# Production stage
FROM node:18-alpine AS runner

WORKDIR /app

# Copy built application
COPY --from=builder /app/.next ./.next
COPY --from=builder /app/node_modules ./node_modules
COPY --from=builder /app/package.json ./package.json

# Create non-root user
RUN addgroup -g nodejs && adduser -S nodejs -G nodejs
USER nodejs

EXPOSE 3000

CMD ["npm", "start"]
```

## 🚀 Deployment Steps

### 1. Server Preparation
```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install required packages
sudo apt install -y nginx php8.2-fpm php8.2-mysql php8.2-xml php8.2-mbstring php8.2-curl php8.2-gd php8.2-zip php8.2-bcmath php8.2-intl php8.2-opcache mysql-server certbot python3-certbot-nginx

# Install Node.js
curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
sudo apt-get install -y nodejs

# Install PM2 for process management
sudo npm install -g pm2
```

### 2. Application Deployment
```bash
# Clone repository
git clone https://github.com/your-org/hrms.git /var/www/hrms
cd /var/www/hrms

# Backend setup
cd backend
composer install --no-dev --optimize-autoloader
chmod -R 755 storage logs

# Frontend setup
cd ../frontend
npm install
npm run build

# Set permissions
sudo chown -R www-data:www-data /var/www/hrms
sudo chmod -R 755 /var/www/hrms
```

### 3. SSL Certificate Setup
```bash
# Obtain SSL certificate
sudo certbot --nginx -d yourdomain.com --email admin@yourdomain.com

# Test auto-renewal
sudo certbot renew --dry-run
```

### 4. Service Configuration
```bash
# Enable services
sudo systemctl enable nginx
sudo systemctl enable php8.2-fpm
sudo systemctl enable mysql

# Start services
sudo systemctl start nginx
sudo systemctl start php8.2-fpm
sudo systemctl start mysql

# Configure PM2 for Node.js (if needed)
pm2 ecosystem.config.js --env production
pm2 start hrms-frontend
pm2 save
pm2 startup
```

## 🔒 Security Hardening

### 1. Firewall Configuration
```bash
# Configure UFW
sudo ufw enable
sudo ufw allow ssh
sudo ufw allow 'Nginx Full'
sudo ufw deny 3306  # MySQL from external
```

### 2. Database Security
```sql
-- Remove test database
DROP DATABASE IF EXISTS test;

-- Remove anonymous users
DELETE FROM mysql.user WHERE User='';

-- Set root password
ALTER USER 'root'@'localhost' IDENTIFIED BY 'strong_root_password';

-- Remove remote root access
DELETE FROM mysql.user WHERE User='root' AND Host NOT IN ('localhost', '127.0.0.1', '::1');
FLUSH PRIVILEGES;
```

### 3. File Permissions
```bash
# Secure sensitive files
sudo chmod 600 /var/www/hrms/backend/.env
sudo chmod 600 /var/www/hrms/frontend/.env.local

# Set proper ownership
sudo chown www-data:www-data /var/www/hrms/backend/storage
sudo chown www-data:www-data /var/www/hrms/backend/logs
```

## 📊 Monitoring & Logging

### 1. Application Monitoring
```bash
# PM2 monitoring
pm2 monit

# Nginx status
sudo nginx -t
sudo systemctl status nginx

# PHP-FPM status
sudo systemctl status php8.2-fpm
```

### 2. Log Management
```bash
# Log rotation setup
sudo nano /etc/logrotate.d/hrms

# Content:
/var/log/nginx/hrms_*.log {
    daily
    missingok
    rotate 52
    compress
    delaycompress
    notifempty
    create 644 www-data www-data
    postrotate
        systemctl reload nginx
    endscript
}
```

### 3. Health Checks
Create health check endpoint in backend:

```php
// backend/public/health.php
<?php
header('Content-Type: application/json');

$checks = [
    'database' => testDatabaseConnection(),
    'cache' => testCache(),
    'storage' => testStorage(),
    'ssl' => isset($_SERVER['HTTPS']),
];

echo json_encode([
    'status' => array_reduce($checks, fn($carry, $item) => $carry && $item, true),
    'checks' => $checks,
    'timestamp' => date('c'),
]);
?>
```

## 🔄 CI/CD Pipeline

### GitHub Actions Workflow
Create `.github/workflows/deploy.yml`:

```yaml
name: Deploy to Production

on:
  push:
    branches: [main]

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v3
      
      - name: Setup Node.js
        uses: actions/setup-node@v3
        with:
          node-version: '18'
          
      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
          extensions: mbstring, xml, curl, gd, zip, bcmath, intl, pdo, mysql
          
      - name: Install Dependencies
        run: |
          cd frontend && npm ci
          cd ../backend && composer install --no-dev
          
      - name: Build Frontend
        run: cd frontend && npm run build
        
      - name: Deploy to Server
        uses: appleboy/ssh-action@v0.1.5
        with:
          host: ${{ secrets.HOST }}
          username: ${{ secrets.USERNAME }}
          key: ${{ secrets.SSH_KEY }}
          script: |
            cd /var/www/hrms
            git pull origin main
            cd backend && composer install --no-dev --optimize-autoloader
            cd ../frontend && npm ci && npm run build
            sudo systemctl reload nginx
            sudo systemctl reload php8.2-fpm
```

## 🚨 Troubleshooting

### Common Issues

#### 1. 502 Bad Gateway
```bash
# Check PHP-FPM status
sudo systemctl status php8.2-fpm

# Check Nginx error log
sudo tail -f /var/log/nginx/error.log

# Fix permissions
sudo chown -R www-data:www-data /var/run/php
```

#### 2. Database Connection Failed
```bash
# Test MySQL connection
mysql -u hrms_user -p -h localhost hrms_prod

# Check MySQL status
sudo systemctl status mysql

# Review MySQL error log
sudo tail -f /var/log/mysql/error.log
```

#### 3. SSL Certificate Issues
```bash
# Check certificate validity
openssl x509 -in /etc/ssl/certs/yourdomain.com.crt -text -noout

# Test Nginx configuration
sudo nginx -t

# Renew certificate
sudo certbot renew --nginx
```

## 📈 Performance Optimization

### 1. PHP Optimization
```ini
; /etc/php/8.2/fpm/php.ini
memory_limit = 256M
max_execution_time = 300
upload_max_filesize = 10M
post_max_size = 25M
opcache.enable=1
opcache.memory_consumption=128
opcache.max_accelerated_files=4000
opcache.revalidate_freq=2
```

### 2. Nginx Optimization
```nginx
# Add to server block
gzip on;
gzip_vary on;
gzip_proxied any;
gzip_comp_level 6;
gzip_types text/plain text/css application/json application/javascript text/xml application/xml application/xml+rss text/javascript;

# Caching
location ~* \.(jpg|jpeg|png|gif|ico|css|js)$ {
    expires 1y;
    add_header Cache-Control "public, immutable";
}
```

## 🔄 Maintenance

### 1. Backup Strategy
```bash
# Automated backup script
#!/bin/bash
DATE=$(date +%Y%m%d_%H%M%S)
mysqldump -u hrms_user -p hrms_prod > /backups/hrms_$DATE.sql
tar -czf /backups/files_$DATE.tar.gz /var/www/hrms/uploads

# Cleanup old backups (keep 30 days)
find /backups -name "*.sql" -mtime +30 -delete
find /backups -name "*.tar.gz" -mtime +30 -delete
```

### 2. Update Process
```bash
# Zero-downtime deployment
#!/bin/bash

# 1. Backup current version
./scripts/backup.sh

# 2. Deploy new version
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build

# 3. Reload services gracefully
sudo systemctl reload nginx
sudo systemctl reload php8.2-fpm

# 4. Health check
curl -f https://yourdomain.com/health.php
```

## 📞 Support

### Monitoring Services
- **Uptime**: UptimeRobot or Pingdom
- **Performance**: New Relic or Datadog
- **Error Tracking**: Sentry or Rollbar
- **Logs**: ELK Stack or Graylog

### Emergency Contacts
- **Primary**: admin@yourdomain.com
- **Secondary**: ops@yourdomain.com
- **Infrastructure**: infrastructure@yourdomain.com

---

## ✅ Deployment Checklist

- [ ] SSL certificate configured and valid
- [ ] Database created and schema imported
- [ ] Environment variables configured
- [ ] File permissions set correctly
- [ ] Services (Nginx, PHP-FPM, MySQL) running
- [ ] Health checks passing
- [ ] Monitoring configured
- [ ] Backup strategy implemented
- [ ] Security hardening completed
- [ ] Performance optimization applied
- [ ] Documentation updated

This deployment guide ensures a secure, performant, and maintainable HRMS production environment.
