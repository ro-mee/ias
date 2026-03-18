<?php

namespace App\Middleware;

use App\Services\SecurityService;
use App\Helpers\Request;
use App\Helpers\Response;
use Exception;

class RateLimitMiddleware
{
    private SecurityService $securityService;
    private array $config;

    public function __construct()
    {
        $this->securityService = new SecurityService();
        $this->config = [
            'login' => ['max_attempts' => 5, 'window_minutes' => 15],
            'password_reset' => ['max_attempts' => 3, 'window_minutes' => 60],
            'api' => ['max_attempts' => 100, 'window_minutes' => 60],
            'file_upload' => ['max_attempts' => 10, 'window_minutes' => 60]
        ];
    }

    /**
     * Handle rate limiting
     */
    public function handle(Request $request, Response $response, callable $next, string $type = 'api'): void
    {
        $identifier = $this->getIdentifier($request, $type);
        $config = $this->config[$type] ?? $this->config['api'];

        if (!$this->securityService->checkRateLimit($identifier, $config['max_attempts'], $config['window_minutes'])) {
            $this->securityService->logSecurityEvent('rate_limit_exceeded', [
                'identifier' => $identifier,
                'type' => $type,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);

            $response->error('Rate limit exceeded. Please try again later.', 429);
            return;
        }

        // Record this attempt
        $this->securityService->recordRateLimit($identifier);

        // Clean expired rate limits periodically
        if (rand(1, 100) === 1) { // 1% chance to clean
            $this->securityService->cleanExpiredRateLimits();
        }

        // Continue to next middleware/controller
        $next($request, $response);
    }

    /**
     * Get identifier for rate limiting
     */
    private function getIdentifier(Request $request, string $type): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        switch ($type) {
            case 'login':
            case 'password_reset':
                // Use email if available, otherwise IP
                $email = $request->getParam('email') ?? '';
                return $email ? "email:{$email}" : "ip:{$ip}";
            
            case 'api':
                // Use user ID if authenticated, otherwise IP
                $userId = $_SESSION['user_id'] ?? null;
                return $userId ? "user:{$userId}" : "ip:{$ip}";
            
            case 'file_upload':
                // Use user ID and IP combination
                $userId = $_SESSION['user_id'] ?? 'anonymous';
                return "upload:{$userId}:{$ip}";
            
            default:
                return "ip:{$ip}";
        }
    }

    /**
     * Get remaining attempts
     */
    public function getRemainingAttempts(string $identifier, string $type = 'api'): int
    {
        $config = $this->config[$type] ?? $this->config['api'];
        
        $sql = "
            SELECT COUNT(*) as attempts
            FROM rate_limits
            WHERE identifier = ?
            AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ";

        $db = \App\Helpers\Database::getInstance();
        $result = $db->query($sql, [$identifier, $config['window_minutes']]);
        $attempts = $result ? $result[0]['attempts'] : 0;

        return max(0, $config['max_attempts'] - $attempts);
    }

    /**
     * Get reset time
     */
    public function getResetTime(string $identifier, string $type = 'api'): ?string
    {
        $config = $this->config[$type] ?? $this->config['api'];

        $sql = "
            SELECT DATE_ADD(created_at, INTERVAL ? MINUTE) as reset_time
            FROM rate_limits
            WHERE identifier = ?
            ORDER BY created_at DESC
            LIMIT 1
        ";

        $db = \App\Helpers\Database::getInstance();
        $result = $db->query($sql, [$config['window_minutes'], $identifier]);
        
        if ($result) {
            $resetTime = new \DateTime($result[0]['reset_time']);
            $now = new \DateTime();
            
            if ($resetTime > $now) {
                return $resetTime->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * Clear rate limit for identifier
     */
    public function clearRateLimit(string $identifier): void
    {
        $sql = "DELETE FROM rate_limits WHERE identifier = ?";
        $db = \App\Helpers\Database::getInstance();
        $db->query($sql, [$identifier]);
    }
}
