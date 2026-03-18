<?php

namespace App\Middleware;

use App\Helpers\Request;
use App\Helpers\Response;
use App\Services\AuthService;

class AuthMiddleware
{
    private $authService;
    
    public function __construct()
    {
        $this->authService = new AuthService();
    }
    
    /**
     * Handle authentication
     */
    public function handle(Request $request, Response $response, $next)
    {
        // Get authorization header
        $token = $request->getAuthorizationHeader();
        
        if (!$token) {
            $response->unauthorized('Access token required');
            return;
        }
        
        // Verify token
        $payload = $this->authService->verifyToken($token);
        
        if (!$payload) {
            $response->unauthorized('Invalid or expired token');
            return;
        }
        
        // Add user data to request
        $request->user = $payload;
        
        // Continue to next middleware/handler
        $next();
    }
    
    /**
     * Handle optional authentication (token not required)
     */
    public function optional(Request $request, Response $response, $next)
    {
        $token = $request->getAuthorizationHeader();
        
        if ($token) {
            $payload = $this->authService->verifyToken($token);
            if ($payload) {
                $request->user = $payload;
            }
        }
        
        $next();
    }
}
