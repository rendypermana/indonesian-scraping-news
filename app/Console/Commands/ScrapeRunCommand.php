<?php

namespace App\Console\Commands;

use App\Services\ScraperOrchestrator;
use Illuminate\Console\Command;
use Throwable;

class ScrapeRunCommand extends Command
{
    protected $signature = 'scrape:run 
                            {--limit=10 : Jumlah target maksimum yang diproses per batch}
                            {--source= : Filter sumber: detik, kumparan, merdeka, mediaindonesia, atau auto}
                            {--daemon : Jalankan terus-menerus di background}
                            {--sleep=10 : Jeda tidur dalam detik antar iterasi jika daemon aktif}';

    protected $description = 'Menjalankan proses scraping untuk antrean target URL';

    public function handle(ScraperOrchestrator $orchestrator): int
    {
        $limit = (int) $this->option('limit');
        $isDaemon = (bool) $this->option('daemon');
        $sleepSeconds = max(1, (int) $this->option('sleep'));
        $source = $this->resolveSource();

        if ($source === false) {
            $this->error('Opsi --source harus berupa detik, kumparan, merdeka, mediaindonesia, atau auto.');
            return Command::INVALID;
        }

        if (!$isDaemon) {
            $sourceLabel = $source ?: 'semua';
            $this->info("Memulai scraping sumber {$sourceLabel} (limit: {$limit})...");
            $processed = $orchestrator->processPendingTargets($limit, $source ?: null);
            foreach ($orchestrator->getLastRunMessages() as $message) {
                $this->line($message);
            }
            $this->info("Selesai memproses {$processed} target.");
            return Command::SUCCESS;
        }

        $this->info("Scraper daemon aktif (limit batch: {$limit}, sleep: {$sleepSeconds}s). Tekan Ctrl+C untuk berhenti.");

        while (true) {
            try {
                $processed = $orchestrator->processPendingTargets($limit, $source ?: null);
                if ($processed > 0) {
                    $this->line("[" . now()->format('Y-m-d H:i:s') . "] Berhasil memproses {$processed} target.");
                    foreach ($orchestrator->getLastRunMessages() as $message) {
                        $this->line("  {$message}");
                    }
                }
            } catch (Throwable $e) {
                $this->error("[" . now()->format('Y-m-d H:i:s') . "] Error daemon: " . $e->getMessage());
            }

            sleep($sleepSeconds);
        }

        return Command::SUCCESS;
    }

    private function resolveSource(): string|false
    {
        $source = strtolower(trim((string) $this->option('source')));
        if ($source === '') {
            return '';
        }
        if ($source === 'auto') {
            return match (now()->minute % 4) {
                0 => 'detik',
                1 => 'kumparan',
                2 => 'merdeka',
                default => 'mediaindonesia',
            };
        }

        return in_array($source, ['detik', 'kumparan', 'merdeka', 'mediaindonesia'], true) ? $source : false;
    }
}
