<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class DocumentService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get documents with pagination and filtering
     */
    public function getDocuments(
        int $page = 1,
        int $limit = 20,
        string $search = '',
        string $type = '',
        string $department = '',
        string $employeeId = ''
    ): array {
        $offset = ($page - 1) * $limit;
        
        $whereConditions = [];
        $params = [];

        // Build WHERE clause
        if (!empty($search)) {
            $whereConditions[] = "(d.title LIKE ? OR d.description LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ?)";
            $searchParam = "%{$search}%";
            $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
        }

        if (!empty($type)) {
            $whereConditions[] = "d.document_type = ?";
            $params[] = $type;
        }

        if (!empty($department)) {
            $whereConditions[] = "dept.name = ?";
            $params[] = $department;
        }

        if (!empty($employeeId)) {
            $whereConditions[] = "d.employee_id = ?";
            $params[] = $employeeId;
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        // Get total count
        $countSql = "
            SELECT COUNT(*) as total
            FROM documents d
            LEFT JOIN employees e ON d.employee_id = e.id
            LEFT JOIN departments dept ON e.department_id = dept.id
            {$whereClause}
        ";
        $totalResult = $this->db->query($countSql, $params);
        $total = $totalResult[0]['total'];

        // Get documents
        $sql = "
            SELECT 
                d.id,
                d.employee_id,
                d.title,
                d.description,
                d.document_type,
                d.file_name,
                d.file_path,
                d.file_size,
                d.mime_type,
                d.is_public,
                d.expiry_date,
                d.created_at,
                d.updated_at,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                dept.name as department_name,
                e.position_title
            FROM documents d
            LEFT JOIN employees e ON d.employee_id = e.id
            LEFT JOIN departments dept ON e.department_id = dept.id
            {$whereClause}
            ORDER BY d.created_at DESC
            LIMIT ? OFFSET ?
        ";
        $params[] = $limit;
        $params[] = $offset;

        $documents = $this->db->query($sql, $params);

        return [
            'data' => $documents,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit)
            ]
        ];
    }

    /**
     * Get document by ID
     */
    public function getDocumentById(int $id): ?array
    {
        $sql = "
            SELECT 
                d.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                dept.name as department_name,
                e.position_title
            FROM documents d
            LEFT JOIN employees e ON d.employee_id = e.id
            LEFT JOIN departments dept ON e.department_id = dept.id
            WHERE d.id = ?
        ";

        $result = $this->db->query($sql, [$id]);
        return $result ? $result[0] : null;
    }

    /**
     * Upload document
     */
    public function uploadDocument(array $fileData, array $metadata): array
    {
        $this->db->beginTransaction();

        try {
            // Validate file
            if (!$this->validateFile($fileData)) {
                throw new Exception('Invalid file format or size');
            }

            // Generate unique filename
            $fileName = $this->generateUniqueFileName($fileData['name']);
            $filePath = $this->getUploadPath() . '/' . $fileName;

            // Move file to upload directory
            if (!move_uploaded_file($fileData['tmp_name'], $filePath)) {
                throw new Exception('Failed to upload file');
            }

            // Insert document record
            $sql = "
                INSERT INTO documents (
                    employee_id, title, description, document_type, file_name,
                    file_path, file_size, mime_type, is_public,
                    expiry_date, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ";

            $params = [
                $metadata['employee_id'],
                $metadata['title'],
                $metadata['description'] ?? '',
                $metadata['document_type'],
                $fileName,
                $filePath,
                $fileData['size'],
                $fileData['type'],
                $metadata['is_public'] ?? false,
                $metadata['expiry_date'] ?? null
            ];

            $this->db->query($sql, $params);
            $documentId = $this->db->lastInsertId();

            $this->db->commit();

            Logger::info("Document uploaded: ID {$documentId}, File: {$fileName}");

            return $this->getDocumentById($documentId);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Upload employee document
     */
    public function uploadEmployeeDocument(int $employeeId, array $fileData): array
    {
        $metadata = [
            'employee_id' => $employeeId,
            'title' => pathinfo($fileData['name'], PATHINFO_FILENAME),
            'document_type' => $this->detectDocumentType($fileData['name']),
            'is_public' => false
        ];

        return $this->uploadDocument($fileData, $metadata);
    }

    /**
     * Update document
     */
    public function updateDocument(int $id, array $data): ?array
    {
        $this->db->beginTransaction();

        try {
            $document = $this->getDocumentById($id);
            if (!$document) {
                throw new Exception('Document not found');
            }

            $updateFields = [];
            $params = [];

            $allowedFields = [
                'title', 'description', 'document_type', 'is_public', 'expiry_date'
            ];

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateFields[] = "{$field} = ?";
                    $params[] = $data[$field];
                }
            }

            if (empty($updateFields)) {
                throw new Exception('No valid fields to update');
            }

            $updateFields[] = 'updated_at = NOW()';
            $params[] = $id;

            $sql = "UPDATE documents SET " . implode(', ', $updateFields) . " WHERE id = ?";
            $this->db->query($sql, $params);

            $this->db->commit();

            Logger::info("Document updated: ID {$id}");

            return $this->getDocumentById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Delete document
     */
    public function deleteDocument(int $id): bool
    {
        $this->db->beginTransaction();

        try {
            $document = $this->getDocumentById($id);
            if (!$document) {
                return false;
            }

            // Delete physical file
            if (file_exists($document['file_path'])) {
                unlink($document['file_path']);
            }

            // Delete database record
            $sql = "DELETE FROM documents WHERE id = ?";
            $result = $this->db->query($sql, [$id]);

            $this->db->commit();

            if ($result) {
                Logger::info("Document deleted: ID {$id}, File: {$document['file_name']}");
            }

            return $result;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get employee documents
     */
    public function getEmployeeDocuments(int $employeeId): array
    {
        $sql = "
            SELECT 
                d.*,
                dt.name as document_type_name,
                dt.color as document_type_color
            FROM documents d
            LEFT JOIN document_types dt ON d.document_type = dt.name
            WHERE d.employee_id = ?
            ORDER BY d.created_at DESC
        ";

        return $this->db->query($sql, [$employeeId]);
    }

    /**
     * Get document types
     */
    public function getDocumentTypes(): array
    {
        $sql = "
            SELECT * FROM document_types 
            WHERE is_active = 1 
            ORDER BY name
        ";

        return $this->db->query($sql);
    }

    /**
     * Download document
     */
    public function downloadDocument(int $id, int $userId): array
    {
        $document = $this->getDocumentById($id);
        if (!$document) {
            throw new Exception('Document not found');
        }

        // Check permissions
        if (!$this->canAccessDocument($document, $userId)) {
            throw new Exception('Access denied');
        }

        // Check if file exists
        if (!file_exists($document['file_path'])) {
            throw new Exception('File not found');
        }

        // Log download
        $this->logDocumentAccess($id, $userId, 'download');

        return $document;
    }

    /**
     * Share document
     */
    public function shareDocument(int $id, array $shareData, int $userId): bool
    {
        $document = $this->getDocumentById($id);
        if (!$document) {
            throw new Exception('Document not found');
        }

        // Check permissions
        if (!$this->canAccessDocument($document, $userId)) {
            throw new Exception('Access denied');
        }

        $this->db->beginTransaction();

        try {
            $sql = "
                INSERT INTO document_shares (
                    document_id, shared_by, shared_with, access_level,
                    expires_at, created_at
                ) VALUES (?, ?, ?, ?, ?, NOW())
            ";

            $this->db->query($sql, [
                $id,
                $userId,
                $shareData['shared_with'],
                $shareData['access_level'] ?? 'read',
                $shareData['expires_at'] ?? null
            ]);

            $this->db->commit();

            Logger::info("Document shared: ID {$id}, By: {$userId}");

            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get document statistics
     */
    public function getDocumentStatistics(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total_documents,
                COUNT(CASE WHEN is_public = 1 THEN 1 END) as public_documents,
                COUNT(CASE WHEN is_public = 0 THEN 1 END) as private_documents,
                COUNT(CASE WHEN expiry_date IS NOT NULL AND expiry_date < NOW() THEN 1 END) as expired_documents,
                COUNT(CASE WHEN expiry_date IS NOT NULL AND expiry_date >= NOW() THEN 1 END) as active_documents,
                SUM(file_size) as total_storage,
                COUNT(DISTINCT employee_id) as employees_with_documents,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as uploaded_last_30_days
            FROM documents
        ";

        $result = $this->db->query($sql);
        $stats = $result ? $result[0] : [];

        // Get document type breakdown
        $typeSql = "
            SELECT 
                document_type,
                COUNT(*) as count,
                SUM(file_size) as total_size
            FROM documents
            GROUP BY document_type
            ORDER BY count DESC
        ";

        $stats['type_breakdown'] = $this->db->query($typeSql);

        return $stats;
    }

    /**
     * Get expired documents
     */
    public function getExpiredDocuments(): array
    {
        $sql = "
            SELECT 
                d.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email
            FROM documents d
            LEFT JOIN employees e ON d.employee_id = e.id
            WHERE d.expiry_date IS NOT NULL AND d.expiry_date < NOW()
            ORDER BY d.expiry_date ASC
        ";

        return $this->db->query($sql);
    }

    /**
     * Get documents expiring soon
     */
    public function getDocumentsExpiringSoon(int $days = 30): array
    {
        $sql = "
            SELECT 
                d.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                DATEDIFF(d.expiry_date, NOW()) as days_until_expiry
            FROM documents d
            LEFT JOIN employees e ON d.employee_id = e.id
            WHERE d.expiry_date IS NOT NULL 
            AND d.expiry_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL ? DAY)
            ORDER BY d.expiry_date ASC
        ";

        return $this->db->query($sql, [$days]);
    }

    /**
     * Archive old documents
     */
    public function archiveOldDocuments(int $daysOld = 365): int
    {
        $this->db->beginTransaction();

        try {
            // Get documents to archive
            $sql = "
                SELECT id, file_path
                FROM documents
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ";

            $documents = $this->db->query($sql, [$daysOld]);
            $archivedCount = 0;

            foreach ($documents as $document) {
                try {
                    // Move to archive directory
                    $archivePath = $this->getArchivePath() . '/' . basename($document['file_path']);
                    
                    if (file_exists($document['file_path'])) {
                        rename($document['file_path'], $archivePath);
                        
                        // Update database record
                        $updateSql = "
                            UPDATE documents 
                            SET is_archived = 1, archived_at = NOW()
                            WHERE id = ?
                        ";
                        
                        $this->db->query($updateSql, [$document['id']]);
                        $archivedCount++;
                    }
                } catch (Exception $e) {
                    Logger::error("Failed to archive document {$document['id']}: " . $e->getMessage());
                }
            }

            $this->db->commit();

            Logger::info("Documents archived: {$archivedCount} documents older than {$daysOld} days");

            return $archivedCount;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get document access logs
     */
    public function getDocumentAccessLogs(int $documentId = null, int $userId = null): array
    {
        $whereConditions = [];
        $params = [];

        if ($documentId) {
            $whereConditions[] = "document_id = ?";
            $params[] = $documentId;
        }

        if ($userId) {
            $whereConditions[] = "user_id = ?";
            $params[] = $userId;
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        $sql = "
            SELECT 
                dal.*,
                e.first_name as user_first_name,
                e.last_name as user_last_name,
                d.title as document_title
            FROM document_access_logs dal
            LEFT JOIN employees e ON dal.user_id = e.id
            LEFT JOIN documents d ON dal.document_id = d.id
            {$whereClause}
            ORDER BY dal.accessed_at DESC
            LIMIT 100
        ";

        return $this->db->query($sql, $params);
    }

    // Private helper methods

    private function validateFile(array $file): bool
    {
        // Check file size (max 10MB)
        $maxSize = 10 * 1024 * 1024; // 10MB
        if ($file['size'] > $maxSize) {
            return false;
        }

        // Check file type
        $allowedTypes = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'image/jpeg',
            'image/png',
            'image/gif',
            'text/plain'
        ];

        return in_array($file['type'], $allowedTypes);
    }

    private function generateUniqueFileName(string $originalName): string
    {
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $filename = pathinfo($originalName, PATHINFO_FILENAME);
        
        // Sanitize filename
        $filename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $filename);
        
        // Add timestamp to make it unique
        return $filename . '_' . time() . '.' . $extension;
    }

    private function getUploadPath(): string
    {
        $uploadPath = $_SERVER['DOCUMENT_ROOT'] . '/uploads/documents';
        
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        return $uploadPath;
    }

    private function getArchivePath(): string
    {
        $archivePath = $_SERVER['DOCUMENT_ROOT'] . '/uploads/archive';
        
        if (!is_dir($archivePath)) {
            mkdir($archivePath, 0755, true);
        }

        return $archivePath;
    }

    private function detectDocumentType(string $filename): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        $typeMap = [
            'pdf' => 'PDF',
            'doc' => 'Word Document',
            'docx' => 'Word Document',
            'xls' => 'Excel Spreadsheet',
            'xlsx' => 'Excel Spreadsheet',
            'jpg' => 'Image',
            'jpeg' => 'Image',
            'png' => 'Image',
            'gif' => 'Image',
            'txt' => 'Text Document'
        ];

        return $typeMap[$extension] ?? 'Other';
    }

    private function canAccessDocument(array $document, int $userId): bool
    {
        // Document is public
        if ($document['is_public']) {
            return true;
        }

        // User owns the document
        if ($document['employee_id'] == $userId) {
            return true;
        }

        // Check if document is shared with user
        $sql = "
            SELECT COUNT(*) as count
            FROM document_shares
            WHERE document_id = ? AND shared_with = ?
            AND (expires_at IS NULL OR expires_at > NOW())
        ";

        $result = $this->db->query($sql, [$document['id'], $userId]);
        return $result && $result[0]['count'] > 0;
    }

    private function logDocumentAccess(int $documentId, int $userId, string $action): void
    {
        $sql = "
            INSERT INTO document_access_logs (
                document_id, user_id, action, ip_address, user_agent, accessed_at
            ) VALUES (?, ?, ?, ?, ?, NOW())
        ";

        $this->db->query($sql, [
            $documentId,
            $userId,
            $action,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
}
