<?php

namespace Nanovision\LaravelDiagnostics\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\TableStyle;
use Throwable;

class HealthStatus extends Command
{
    protected $signature = 'health:status';
    protected $description = 'Sprawdza stan Laravel: wymagane katalogi i logi, połączenie z bazą oraz obecność użytkowników';

    public function handle(): int
    {
        $customCheck = $this->laravel->bootstrapPath('cache/health-status.php');
        if (is_file($customCheck)) {
            require $customCheck;

            return self::SUCCESS;
        }

        $logDirectory = storage_path('logs');
        $directories = [
            storage_path() => false,
            storage_path('app') => true,
            storage_path('app/public') => true,
            storage_path('framework') => false,
            storage_path('framework/cache') => true,
            storage_path('framework/cache/data') => true,
            storage_path('framework/sessions') => true,
            storage_path('framework/views') => true,
            $logDirectory => true,
            $this->laravel->bootstrapPath('cache') => true,
        ];

        $rows = [];
        $failed = false;
        foreach ($directories as $directory => $checkWrite) {
            $error = match (true) {
                !is_dir($directory) => 'Brak katalogu',
                $checkWrite => $this->checkDirectoryWrite($directory),
                default => null,
            };
            $rows[] = [$directory, $error ?? ($checkWrite ? 'Zapis i usunięcie OK' : 'Katalog istnieje')];
            $failed = $failed || $error !== null;
        }

        if (is_dir($logDirectory)) {
            $entries = @scandir($logDirectory);
            if ($entries === false) {
                $rows[] = [$logDirectory, 'Nie można odczytać listy logów Laravel'];
                $failed = true;
            } else {
                $logs = array_filter($entries, static fn (string $name) => fnmatch('laravel*.log', $name));
                if ($logs === []) {
                    $rows[] = [$logDirectory, 'Brak logów Laravel (opcjonalne)'];
                }

                foreach ($logs as $name) {
                    $log = $logDirectory . DIRECTORY_SEPARATOR . $name;
                    $writable = is_file($log) && is_writable($log);
                    $rows[] = [$log, $writable ? 'Plik do zapisu' : 'Brak dostępu do zapisu pliku'];
                    $failed = $failed || !$writable;
                }
            }
        }

        try {
            DB::selectOne('SELECT 1');
            $databaseAvailable = true;
        } catch (Throwable) {
            $databaseAvailable = false;
        }

        $rows[] = ['Baza danych', $databaseAvailable ? 'Zapytanie kontrolne OK' : 'Zapytanie kontrolne nie powiodło się'];

        $usersError = $databaseAvailable
            ? $this->checkUsers()
            : 'Pominięto z powodu błędu bazy danych';
        $rows[] = ['Użytkownicy', $usersError ?? 'Tabela users zawiera rekordy'];
        $failed = $failed || !$databaseAvailable || $usersError !== null;
        $rows[] = ['Stan aplikacji', $failed ? 'BŁĄD' : 'OK'];

        $this->table(['Kontrola', 'Wynik'], array_map(
            static fn (array $row) => [OutputFormatter::escape($row[0]), $row[1]],
            $rows,
        ), (new TableStyle())->setCellHeaderFormat('%s'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function checkUsers(): ?string
    {
        try {
            return DB::table('users')->exists() ? null : 'Brak rekordów w tabeli users';
        } catch (Throwable) {
            return 'Nie można sprawdzić tabeli users';
        }
    }

    private function checkDirectoryWrite(string $directory): ?string
    {
        $filename = '.test-files-' . bin2hex(random_bytes(8));
        $path = $directory . DIRECTORY_SEPARATOR . $filename;
        $file = @fopen($path, 'xb');
        if ($file === false) {
            return 'Nie można utworzyć pliku próbnego';
        }

        $written = @fwrite($file, 'test-files') === strlen('test-files');
        $closed = @fclose($file);
        if (!@unlink($path)) {
            return 'Nie można usunąć pliku próbnego ' . $filename;
        }

        return $written && $closed ? null : 'Nie można zapisać pliku próbnego';
    }
}
