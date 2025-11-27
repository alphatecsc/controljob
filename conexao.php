<?php
$host = 'serverless-us-central1.sysp0000.db2.skysql.com';
$db   = 'tecontrole';
$user = 'dbpgf21759959';
$pass = 'Trevor@0511';
$port = 4025;
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset;sslmode=REQUIRED";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    // Ativa o SSL para conexão MariaDB SkySQL
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    PDO::MYSQL_ATTR_SSL_CA => __DIR__ . '/BaltimoreCyberTrustRoot.crt.pem'
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     throw new \PDOException($e->getMessage(), (int)$e->getCode());
}
