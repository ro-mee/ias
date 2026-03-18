<?php

namespace App\Helpers;

class Response
{
    /**
     * Send JSON response
     */
    public function json($data, $statusCode = 200, $headers = [])
    {
        // Set default headers
        header('Content-Type: application/json');
        header('Cache-Control: no-cache, must-revalidate');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        
        // Set custom headers
        foreach ($headers as $name => $value) {
            header("{$name}: {$value}");
        }
        
        // Set status code
        http_response_code($statusCode);
        
        // Send JSON response
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
    
    /**
     * Send success response
     */
    public function success($data = null, $message = 'Success', $statusCode = 200)
    {
        $response = [
            'success' => true,
            'message' => $message,
            'data' => $data,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $this->json($response, $statusCode);
    }
    
    /**
     * Send error response
     */
    public function error($message = 'Error', $statusCode = 400, $errors = null)
    {
        $response = [
            'success' => false,
            'message' => $message,
            'errors' => $errors,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $this->json($response, $statusCode);
    }
    
    /**
     * Send validation error response
     */
    public function validationError($errors, $message = 'Validation failed')
    {
        $this->error($message, 422, $errors);
    }
    
    /**
     * Send unauthorized response
     */
    public function unauthorized($message = 'Unauthorized')
    {
        $this->error($message, 401);
    }
    
    /**
     * Send forbidden response
     */
    public function forbidden($message = 'Forbidden')
    {
        $this->error($message, 403);
    }
    
    /**
     * Send not found response
     */
    public function notFound($message = 'Resource not found')
    {
        $this->error($message, 404);
    }
    
    /**
     * Send method not allowed response
     */
    public function methodNotAllowed($message = 'Method not allowed')
    {
        $this->error($message, 405);
    }
    
    /**
     * Send server error response
     */
    public function serverError($message = 'Internal server error')
    {
        $this->error($message, 500);
    }
    
    /**
     * Send paginated response
     */
    public function paginated($data, $pagination, $message = 'Success')
    {
        $response = [
            'success' => true,
            'message' => $message,
            'data' => $data,
            'pagination' => [
                'current_page' => $pagination['current_page'],
                'per_page' => $pagination['per_page'],
                'total' => $pagination['total'],
                'total_pages' => $pagination['total_pages'],
                'has_next' => $pagination['has_next'],
                'has_prev' => $pagination['has_prev']
            ],
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $this->json($response);
    }
    
    /**
     * Send file download response
     */
    public function download($filePath, $fileName = null, $contentType = null)
    {
        if (!file_exists($filePath)) {
            $this->notFound('File not found');
        }
        
        if ($fileName === null) {
            $fileName = basename($filePath);
        }
        
        if ($contentType === null) {
            $contentType = $this->getMimeType($filePath);
        }
        
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: private, no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        readfile($filePath);
        exit;
    }
    
    /**
     * Send file view response
     */
    public function file($filePath, $contentType = null)
    {
        if (!file_exists($filePath)) {
            $this->notFound('File not found');
        }
        
        if ($contentType === null) {
            $contentType = $this->getMimeType($filePath);
        }
        
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: public, max-age=3600');
        
        readfile($filePath);
        exit;
    }
    
    /**
     * Get MIME type for file
     */
    private function getMimeType($filePath)
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        $mimeTypes = [
            'txt' => 'text/plain',
            'html' => 'text/html',
            'htm' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'xml' => 'application/xml',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip' => 'application/zip',
            'rar' => 'application/x-rar-compressed',
            'tar' => 'application/x-tar',
            'gz' => 'application/gzip',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            'ico' => 'image/x-icon',
            'svg' => 'image/svg+xml',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'mp4' => 'video/mp4',
            'avi' => 'video/x-msvideo',
            'mov' => 'video/quicktime'
        ];
        
        return $mimeTypes[$extension] ?? 'application/octet-stream';
    }
    
    /**
     * Send CORS preflight response
     */
    public function cors()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Max-Age: 86400');
        http_response_code(200);
        exit;
    }
    
    /**
     * Send redirect response
     */
    public function redirect($url, $statusCode = 302)
    {
        header("Location: {$url}", true, $statusCode);
        exit;
    }
    
    /**
     * Send no content response
     */
    public function noContent()
    {
        http_response_code(204);
        exit;
    }
}
