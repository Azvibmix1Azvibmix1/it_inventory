<?php
/*
 * PDO Database Class
 */
class Database {
    private $host;
    private $user;
    private $pass;
    private $dbname;
    private $charset;

    private $dbh;
    private $stmt;
    private $error;

    public function __construct() {
        $this->host    = defined('DB_HOST') ? DB_HOST : 'localhost';
        $this->user    = defined('DB_USER') ? DB_USER : 'root';
        $this->pass    = defined('DB_PASS') ? DB_PASS : '';
        $this->dbname  = defined('DB_NAME') ? DB_NAME : 'it_inventory';
        // charset يدخل DSN: قائمة بيضاء حتى لا يتحول لقيمة DSN إضافية
        $charset = defined('DB_CHARSET') ? strtolower((string)DB_CHARSET) : 'utf8mb4';
        $this->charset = in_array($charset, ['utf8mb4', 'utf8'], true) ? $charset : 'utf8mb4';

        $dsn = "mysql:host={$this->host};dbname={$this->dbname};charset={$this->charset}";
        $options = [
            PDO::ATTR_PERSISTENT         => true,
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        ];

        try {
            $this->dbh = new PDO($dsn, $this->user, $this->pass, $options);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            if (defined('APP_ENV') && APP_ENV === 'production') {
                die('ما قدرنا نتصل بقاعدة البيانات.');
            }
            die('Database Connection Error: ' . htmlspecialchars($this->error));
        }
    }

    /** نمط LIKE «يحتوي» مع تهريب % و _ و \ حتى لا تعمل كـ wildcards من بحث المستخدم */
    public static function likeContains(string $value): string {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value) . '%';
    }

    public function getConnection() {
        return $this->dbh;
    }

    public function query($sql) {
        $this->stmt = $this->dbh->prepare($sql);
    }

    public function bind($param, $value, $type = null) {
        if (is_null($type)) {
            switch (true) {
                case is_int($value):
                    $type = PDO::PARAM_INT;
                    break;
                case is_bool($value):
                    $type = PDO::PARAM_BOOL;
                    break;
                case is_null($value):
                    $type = PDO::PARAM_NULL;
                    break;
                default:
                    $type = PDO::PARAM_STR;
            }
        }
        $this->stmt->bindValue($param, $value, $type);
    }

    public function execute() {
        return $this->stmt->execute();
    }

    public function resultSet() {
        $this->execute();
        return $this->stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function single() {
        $this->execute();
        return $this->stmt->fetch(PDO::FETCH_OBJ);
    }

    public function rowCount() {
        return $this->stmt->rowCount();
    }

    public function lastInsertId() {
        return $this->dbh->lastInsertId();
    }

    public function beginTransaction() {
        return $this->dbh->beginTransaction();
    }

    public function commit() {
        return $this->dbh->commit();
    }

    public function rollBack() {
        return $this->dbh->rollBack();
    }
}