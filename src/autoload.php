<?php
// src/autoload.php

spl_autoload_register(function ($class) {
    // Prefix namespace cho dự án
    $prefix = 'App\\';

    // Thư mục gốc chứa source code
    $base_dir = __DIR__ . '/';

    // Kiểm tra xem class có sử dụng prefix này không
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    // Lấy tên class tương ứng (bỏ prefix)
    $relative_class = substr($class, $len);

    // Thay thế namespace separator bằng directory separator
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    // Nếu file tồn tại thì require nó
    if (file_exists($file)) {
        require $file;
    }
});
