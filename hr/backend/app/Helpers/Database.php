<?php

namespace App\Helpers;

use PDO;
use PDOException;
use Exception;

class Database
{
    private static $instance = null;
    private $connection;
    private $statement;
    
    public function __construct()
    {
        $this->connect();
    }
    
    /**
     * Get database instance (Singleton pattern)
     */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Establish database connection
     */
    private function connect()
    {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            
            $options = array_merge(DB_OPTIONS, [
                PDO::ATTR_PERSISTENT => DB_PERSISTENT,
                PDO::ATTR_TIMEOUT => DB_TIMEOUT
            ]);
            
            $this->connection = new PDO($dsn, DB_USER, DB_PASSWORD, $options);
            
            // Set error mode
            $this->connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // Set timezone
            $this->connection->exec("SET time_zone = '+00:00'");
            
        } catch (PDOException $e) {
            // Log error
            error_log("Database connection failed: " . $e->getMessage());
            
            // Throw exception for handling
            throw new Exception("Database connection failed");
        }
    }
    
    /**
     * Get PDO connection
     */
    public function getConnection()
    {
        return $this->connection;
    }
    
    /**
     * Prepare and execute query
     */
    public function query($sql, $params = [])
    {
        try {
            $this->statement = $this->connection->prepare($sql);
            $this->statement->execute($params);
            return $this;
        } catch (PDOException $e) {
            error_log("Query failed: " . $e->getMessage() . " SQL: " . $sql);
            throw new Exception("Query execution failed");
        }
    }
    
    /**
     * Get single record
     */
    public function fetch()
    {
        return $this->statement->fetch();
    }
    
    /**
     * Get multiple records
     */
    public function fetchAll()
    {
        return $this->statement->fetchAll();
    }
    
    /**
     * Get single column value
     */
    public function fetchColumn($column = 0)
    {
        return $this->statement->fetchColumn($column);
    }
    
    /**
     * Get number of affected rows
     */
    public function rowCount()
    {
        return $this->statement->rowCount();
    }
    
    /**
     * Get last inserted ID
     */
    public function lastInsertId()
    {
        return $this->connection->lastInsertId();
    }
    
    /**
     * Begin transaction
     */
    public function beginTransaction()
    {
        return $this->connection->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit()
    {
        return $this->connection->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback()
    {
        return $this->connection->rollback();
    }
    
    /**
     * Check if in transaction
     */
    public function inTransaction()
    {
        return $this->connection->inTransaction();
    }
    
    /**
     * Execute raw SQL
     */
    public function exec($sql)
    {
        try {
            return $this->connection->exec($sql);
        } catch (PDOException $e) {
            error_log("Exec failed: " . $e->getMessage() . " SQL: " . $sql);
            throw new Exception("SQL execution failed");
        }
    }
    
    /**
     * Quote string for safe SQL
     */
    public function quote($string)
    {
        return $this->connection->quote($string);
    }
    
    /**
     * Get table columns
     */
    public function getTableColumns($table)
    {
        $sql = "DESCRIBE `" . $table . "`";
        $this->query($sql);
        $columns = $this->fetchAll();
        
        return array_map(function($column) {
            return $column['Field'];
        }, $columns);
    }
    
    /**
     * Check if table exists
     */
    public function tableExists($table)
    {
        $sql = "SHOW TABLES LIKE :table";
        $this->query($sql, ['table' => $table]);
        return $this->rowCount() > 0;
    }
    
    /**
     * Get table structure
     */
    public function getTableStructure($table)
    {
        $sql = "DESCRIBE `" . $table . "`";
        $this->query($sql);
        return $this->fetchAll();
    }
    
    /**
     * Create backup of database
     */
    public function createBackup($filename = null)
    {
        if ($filename === null) {
            $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        }
        
        $backupPath = DB_BACKUP_PATH . '/' . $filename;
        
        // Create backup directory if not exists
        if (!is_dir(DB_BACKUP_PATH)) {
            mkdir(DB_BACKUP_PATH, 0755, true);
        }
        
        // Get all tables
        $sql = "SHOW TABLES";
        $this->query($sql);
        $tables = $this->fetchAll();
        
        $backup = "-- HRMS Database Backup\n";
        $backup .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
        
        foreach ($tables as $table) {
            $tableName = array_values($table)[0];
            
            // Get create table statement
            $sql = "SHOW CREATE TABLE `" . $tableName . "`";
            $this->query($sql);
            $createTable = $this->fetch();
            
            $backup .= "-- Table: " . $tableName . "\n";
            $backup .= $createTable['Create Table'] . ";\n\n";
            
            // Get table data
            $sql = "SELECT * FROM `" . $tableName . "`";
            $this->query($sql);
            $rows = $this->fetchAll();
            
            if (!empty($rows)) {
                $backup .= "-- Data for table: " . $tableName . "\n";
                $backup .= "INSERT INTO `" . $tableName . "` VALUES\n";
                
                $values = [];
                foreach ($rows as $row) {
                    $escapedValues = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $escapedValues[] = 'NULL';
                        } else {
                            $escapedValues[] = "'" . addslashes($value) . "'";
                        }
                    }
                    $values[] = "(" . implode(", ", $escapedValues) . ")";
                }
                
                $backup .= implode(",\n", $values) . ";\n\n";
            }
        }
        
        // Write backup to file
        file_put_contents($backupPath, $backup);
        
        return $backupPath;
    }
    
    /**
     * Restore database from backup
     */
    public function restoreBackup($filename)
    {
        $backupPath = DB_BACKUP_PATH . '/' . $filename;
        
        if (!file_exists($backupPath)) {
            throw new Exception("Backup file not found");
        }
        
        $sql = file_get_contents($backupPath);
        
        // Split SQL statements
        $statements = array_filter(array_map('trim', explode(";\n", $sql)));
        
        $this->beginTransaction();
        
        try {
            foreach ($statements as $statement) {
                if (!empty($statement) && !preg_match('/^--/', $statement)) {
                    $this->exec($statement);
                }
            }
            
            $this->commit();
            return true;
            
        } catch (Exception $e) {
            $this->rollback();
            throw new Exception("Database restore failed: " . $e->getMessage());
        }
    }
    
    /**
     * Clean old backups
     */
    public function cleanOldBackups($days = DB_BACKUP_RETENTION_DAYS)
    {
        if (!is_dir(DB_BACKUP_PATH)) {
            return;
        }
        
        $files = glob(DB_BACKUP_PATH . '/*.sql');
        $cutoffTime = time() - ($days * 24 * 60 * 60);
        
        foreach ($files as $file) {
            if (filemtime($file) < $cutoffTime) {
                unlink($file);
            }
        }
    }
    
    /**
     * Get database statistics
     */
    public function getStats()
    {
        $stats = [];
        
        // Get database size
        $sql = "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS 'size_mb' 
                FROM information_schema.tables 
                WHERE table_schema = :database";
        $this->query($sql, ['database' => DB_NAME]);
        $stats['size_mb'] = $this->fetchColumn();
        
        // Get table count
        $sql = "SELECT COUNT(*) FROM information_schema.tables 
                WHERE table_schema = :database";
        $this->query($sql, ['database' => DB_NAME]);
        $stats['table_count'] = $this->fetchColumn();
        
        // Get total rows
        $sql = "SELECT SUM(table_rows) FROM information_schema.tables 
                WHERE table_schema = :database";
        $this->query($sql, ['database' => DB_NAME]);
        $stats['total_rows'] = $this->fetchColumn();
        
        return $stats;
    }
    
    /**
     * Close connection
     */
    public function close()
    {
        $this->connection = null;
        self::$instance = null;
    }
    
    /**
     * Destructor
     */
    public function __destruct()
    {
        $this->close();
    }
}
