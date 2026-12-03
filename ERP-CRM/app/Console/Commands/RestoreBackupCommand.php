<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use ZipArchive;

/**
 * Khôi phục file backup .enc (tạo từ Cài đặt → Sao lưu) bằng dòng lệnh, nhanh hơn khôi phục qua web:
 * - Không giới hạn upload / timeout của trình duyệt.
 * - Nạp SQL trong transaction (autocommit=0), tắt kiểm tra khóa ngoại / unique trong lúc nạp.
 * - Tạm hạ innodb_flush_log_at_trx_commit = 2 (không fsync mỗi lệnh), khôi phục lại giá trị cũ sau khi xong.
 */
class RestoreBackupCommand extends Command
{
    protected $signature = 'backup:restore
                            {file : Đường dẫn file backup .enc}
                            {--password= : Mật khẩu giải mã (bỏ trống sẽ hỏi)}
                            {--database= : Khôi phục vào database khác (mặc định: database trong .env)}
                            {--with-files : Khôi phục cả tệp đính kèm nếu là bản sao lưu toàn bộ (ZIP)}
                            {--force : Không hỏi xác nhận}';

    protected $description = 'Giải mã và khôi phục file backup .enc vào database (nhanh hơn khôi phục qua web).';

    public function handle(): int
    {
        ini_set('memory_limit', '-1');

        $file = $this->argument('file');
        if (!is_file($file)) {
            $this->error("Không tìm thấy file: {$file}");
            return self::FAILURE;
        }

        $conn = config('database.connections.mysql');
        $dbName = $this->option('database') ?: $conn['database'];

        $password = $this->option('password') ?: $this->secret('Mật khẩu giải mã file backup');
        if (!$password) {
            $this->error('Chưa nhập mật khẩu.');
            return self::FAILURE;
        }

        $this->warn("Toàn bộ dữ liệu của database [{$dbName}] sẽ bị GHI ĐÈ bằng bản backup.");
        if (!$this->option('force') && !$this->confirm('Tiếp tục khôi phục?', false)) {
            $this->line('Đã hủy.');
            return self::SUCCESS;
        }

        $start = microtime(true);
        $workDir = storage_path('app/restore_cli_' . date('YmdHis'));
        @mkdir($workDir, 0777, true);

        try {
            // 1. Giải mã (cùng thuật toán với DatabaseBackupController)
            $this->line('1/3 Giải mã file...');
            $decrypted = $this->decrypt(file_get_contents($file), $password);
            if ($decrypted === false || $decrypted === '') {
                $this->error('Mật khẩu không đúng hoặc file bị hỏng.');
                return self::FAILURE;
            }

            // 2. Lấy file SQL (bản DB-only hoặc bản toàn bộ dạng ZIP)
            $extractDir = null;
            if (str_starts_with($decrypted, "PK\x03\x04")) {
                $zipPath = $workDir . '/backup.zip';
                file_put_contents($zipPath, $decrypted);
                unset($decrypted);

                $zip = new ZipArchive();
                if ($zip->open($zipPath) !== true) {
                    throw new \RuntimeException('Không mở được gói ZIP sau khi giải mã.');
                }
                $extractDir = $workDir . '/extracted';
                $zip->extractTo($extractDir);
                $zip->close();
                @unlink($zipPath);

                $sqlPath = glob($extractDir . '/*.sql')[0] ?? null;
                if (!$sqlPath) {
                    throw new \RuntimeException('Gói backup không có file .sql.');
                }
            } else {
                $sqlPath = $workDir . '/database.sql';
                // Bỏ dòng cảnh báo của mysqldump nếu bị lẫn vào file
                if (str_contains($decrypted, 'mysqldump: [Warning]')) {
                    $decrypted = preg_replace('/^mysqldump: \[Warning\].*\R/m', '', $decrypted);
                }
                file_put_contents($sqlPath, $decrypted);
                unset($decrypted);
            }
            $this->line(sprintf('   SQL: %.1f MB (%.1fs)', filesize($sqlPath) / 1048576, microtime(true) - $start));

            // 3. Nạp vào MySQL
            $this->line("2/3 Nạp dữ liệu vào [{$dbName}]...");
            $importStart = microtime(true);
            $this->importSql($sqlPath, $dbName, $conn);
            $this->line(sprintf('   Xong (%.1fs)', microtime(true) - $importStart));

            // 4. Tệp đính kèm (bản sao lưu toàn bộ)
            if ($extractDir && $this->option('with-files')) {
                $this->line('3/3 Khôi phục tệp đính kèm...');
                foreach (['storage_public' => storage_path('app/public'), 'storage_tickets' => storage_path('app/technical_tickets')] as $src => $dest) {
                    if (is_dir("{$extractDir}/{$src}")) {
                        \Illuminate\Support\Facades\File::copyDirectory("{$extractDir}/{$src}", $dest);
                    }
                }
            } else {
                $this->line('3/3 Bỏ qua tệp đính kèm' . ($extractDir ? ' (thêm --with-files để khôi phục)' : ' (bản backup chỉ có database)'));
            }

            $this->info(sprintf('Khôi phục thành công trong %.1f giây.', microtime(true) - $start));
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Lỗi: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($workDir);
        }
    }

    private function importSql(string $sqlPath, string $dbName, array $conn): void
    {
        $mysql = 'mysql';
        if (PHP_OS_FAMILY === 'Windows' && file_exists('C:\xampp\mysql\bin\mysql.exe')) {
            $mysql = '"C:\xampp\mysql\bin\mysql.exe"';
        }

        $base = sprintf(
            '%s --user=%s --host=%s --port=%s --default-character-set=utf8mb4 --max-allowed-packet=1024M%s',
            $mysql,
            escapeshellarg((string) $conn['username']),
            escapeshellarg((string) $conn['host']),
            escapeshellarg((string) ($conn['port'] ?? 3306)),
            !empty($conn['password']) ? ' --password=' . escapeshellarg((string) $conn['password']) : ''
        );

        // Tạm giảm fsync khi ghi log InnoDB (cần quyền SUPER; không có quyền thì bỏ qua)
        $oldFlush = trim((string) shell_exec($base . ' -N -e ' . escapeshellarg('SELECT @@GLOBAL.innodb_flush_log_at_trx_commit') . ' 2>&1'));
        $canTune = ctype_digit($oldFlush);
        if ($canTune) {
            shell_exec($base . ' -e ' . escapeshellarg('SET GLOBAL innodb_flush_log_at_trx_commit = 2') . ' 2>&1');
        }

        try {
            // Tắt kiểm tra khóa ngoại / unique trong lúc nạp (không bọc cả file vào 1 transaction để tránh tràn redo/undo log)
            $source = str_replace('\\', '/', $sqlPath);
            $sql = "SET unique_checks=0; SET foreign_key_checks=0; SOURCE {$source}; SET unique_checks=1; SET foreign_key_checks=1;";

            exec($base . ' ' . escapeshellarg($dbName) . ' -e ' . escapeshellarg($sql) . ' 2>&1', $output, $code);
            $errors = array_filter($output, fn ($l) => stripos($l, 'ERROR') !== false);
            if ($code !== 0 || $errors) {
                throw new \RuntimeException('MySQL báo lỗi: ' . implode("\n", array_slice($errors ?: $output, 0, 5)));
            }
        } finally {
            if ($canTune) {
                shell_exec($base . ' -e ' . escapeshellarg('SET GLOBAL innodb_flush_log_at_trx_commit = ' . (int) $oldFlush) . ' 2>&1');
            }
        }
    }

    /** Giống DatabaseBackupController::decrypt (AES-256-CBC, IV ở đầu file). */
    private function decrypt(string $data, string $password)
    {
        $method = 'AES-256-CBC';
        $key = hash('sha256', $password);
        $ivSize = openssl_cipher_iv_length($method);

        return openssl_decrypt(substr($data, $ivSize), $method, $key, OPENSSL_RAW_DATA, substr($data, 0, $ivSize));
    }
}
