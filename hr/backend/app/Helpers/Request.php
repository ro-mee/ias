<?php

namespace App\Helpers;

class Request
{
    private $method;
    private $uri;
    private $params;
    private $headers;
    private $body;
    private $files;
    
    public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'];
        $this->uri = $this->getUri();
        $this->params = $this->getParams();
        $this->headers = $this->getHeaders();
        $this->body = $this->getBody();
        $this->files = $_FILES;
    }
    
    /**
     * Get request method
     */
    public function getMethod()
    {
        return $this->method;
    }
    
    /**
     * Get request URI
     */
    public function getUri()
    {
        $uri = strtok($_SERVER['REQUEST_URI'], '?');
        return rtrim($uri, '/');
    }
    
    /**
     * Get request parameters (GET and POST)
     */
    public function getParams()
    {
        $params = [];
        
        // GET parameters
        if (!empty($_GET)) {
            $params = array_merge($params, $_GET);
        }
        
        // POST parameters (for form data)
        if (!empty($_POST)) {
            $params = array_merge($params, $_POST);
        }
        
        // JSON body parameters
        $body = $this->getJsonBody();
        if ($body !== null) {
            $params = array_merge($params, $body);
        }
        
        return $params;
    }
    
    /**
     * Get specific parameter
     */
    public function getParam($key, $default = null)
    {
        return isset($this->params[$key]) ? $this->params[$key] : $default;
    }
    
    /**
     * Get request headers
     */
    public function getHeaders()
    {
        $headers = [];
        
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            // Fallback for environments without getallheaders()
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
        }
        
        return $headers;
    }
    
    /**
     * Get specific header
     */
    public function getHeader($key, $default = null)
    {
        $key = strtolower($key);
        
        foreach ($this->headers as $name => $value) {
            if (strtolower($name) === $key) {
                return $value;
            }
        }
        
        return $default;
    }
    
    /**
     * Get raw request body
     */
    public function getBody()
    {
        return file_get_contents('php://input');
    }
    
    /**
     * Get JSON decoded body
     */
    public function getJsonBody()
    {
        $body = $this->getBody();
        
        if (empty($body)) {
            return null;
        }
        
        $json = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        
        return $json;
    }
    
    /**
     * Get uploaded files
     */
    public function getFiles()
    {
        return $this->files;
    }
    
    /**
     * Get specific uploaded file
     */
    public function getFile($key)
    {
        return isset($this->files[$key]) ? $this->files[$key] : null;
    }
    
    /**
     * Get client IP address
     */
    public function getClientIp()
    {
        $ipKeys = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Get user agent
     */
    public function getUserAgent()
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }
    
    /**
     * Check if request is AJAX
     */
    public function isAjax()
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
    
    /**
     * Check if request is JSON
     */
    public function isJson()
    {
        return strpos($this->getHeader('Content-Type', ''), 'application/json') !== false;
    }
    
    /**
     * Check if request is HTTPS
     */
    public function isSecure()
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
               $_SERVER['SERVER_PORT'] == 443;
    }
    
    /**
     * Get authorization header
     */
    public function getAuthorizationHeader()
    {
        $header = $this->getHeader('Authorization');
        
        if ($header && preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
            return $matches[1];
        }
        
        return null;
    }
    
    /**
     * Validate request data
     */
    public function validate($rules)
    {
        $errors = [];
        $data = $this->getParams();
        
        foreach ($rules as $field => $fieldRules) {
            $value = $this->getParam($field);
            $rulesArray = explode('|', $fieldRules);
            
            foreach ($rulesArray as $rule) {
                // Handle required rule
                if ($rule === 'required' && empty($value)) {
                    $errors[$field][] = "The {$field} field is required.";
                }
                
                // Handle email rule
                if ($rule === 'email' && !empty($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field][] = "The {$field} must be a valid email address.";
                }
                
                // Handle numeric rule
                if ($rule === 'numeric' && !empty($value) && !is_numeric($value)) {
                    $errors[$field][] = "The {$field} must be a number.";
                }
                
                // Handle min rule (e.g., min:6)
                if (preg_match('/min:(\d+)/', $rule, $matches) && !empty($value)) {
                    $minLength = $matches[1];
                    if (strlen($value) < $minLength) {
                        $errors[$field][] = "The {$field} must be at least {$minLength} characters.";
                    }
                }
                
                // Handle max rule (e.g., max:255)
                if (preg_match('/max:(\d+)/', $rule, $matches) && !empty($value)) {
                    $maxLength = $matches[1];
                    if (strlen($value) > $maxLength) {
                        $errors[$field][] = "The {$field} may not be greater than {$maxLength} characters.";
                    }
                }
                
                // Handle regex rule (e.g., regex:/^[A-Za-z]+$/)
                if (preg_match('/regex:(.+)/', $rule, $matches) && !empty($value)) {
                    $pattern = $matches[1];
                    if (!preg_match($pattern, $value)) {
                        $errors[$field][] = "The {$field} format is invalid.";
                    }
                }
            }
        }
        
        return $errors;
    }
    
    /**
     * Sanitize input data
     */
    public function sanitize($data)
    {
        if (is_array($data)) {
            return array_map([$this, 'sanitize'], $data);
        }
        
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Get all request data (sanitized)
     */
    public function all()
    {
        return $this->sanitize($this->getParams());
    }
    
    /**
     * Get pagination parameters
     */
    public function getPaginationParams()
    {
        $page = (int) $this->getParam('page', 1);
        $limit = min((int) $this->getParam('limit', DEFAULT_PAGE_SIZE), MAX_PAGE_SIZE);
        $offset = ($page - 1) * $limit;
        
        return [
            'page' => $page,
            'limit' => $limit,
            'offset' => $offset
        ];
    }
    
    /**
     * Get sorting parameters
     */
    public function getSortingParams($allowedFields = [])
    {
        $sortBy = $this->getParam('sort_by', 'id');
        $sortOrder = strtolower($this->getParam('sort_order', 'asc'));
        
        // Validate sort order
        if (!in_array($sortOrder, ['asc', 'desc'])) {
            $sortOrder = 'asc';
        }
        
        // Validate sort field if allowed fields provided
        if (!empty($allowedFields) && !in_array($sortBy, $allowedFields)) {
            $sortBy = 'id';
        }
        
        return [
            'sort_by' => $sortBy,
            'sort_order' => $sortOrder
        ];
    }
    
    /**
     * Get filter parameters
     */
    public function getFilterParams($allowedFilters = [])
    {
        $filters = [];
        
        foreach ($allowedFilters as $filter) {
            $value = $this->getParam($filter);
            if ($value !== null) {
                $filters[$filter] = $value;
            }
        }
        
        // Handle date range filters
        $dateFrom = $this->getParam('date_from');
        $dateTo = $this->getParam('date_to');
        
        if ($dateFrom) {
            $filters['date_from'] = $dateFrom;
        }
        
        if ($dateTo) {
            $filters['date_to'] = $dateTo;
        }
        
        // Handle search term
        $search = $this->getParam('search');
        if ($search) {
            $filters['search'] = $search;
        }
        
        return $filters;
    }
}
