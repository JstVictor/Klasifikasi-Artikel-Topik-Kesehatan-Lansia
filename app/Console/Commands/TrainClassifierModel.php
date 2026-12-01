<?php

namespace App\Console\Commands;

use App\Services\ArticleClassifierService;
use Illuminate\Console\Command;

class TrainClassifierModel extends Command
{
    protected $signature = 'bigdata:train-model {--no-cv : Lewati 5-fold cross validation}';

    protected $description = 'Melatih model klasifikasi TF-IDF langsung dari tabel training_articles di DatabaseBigdata';

    public function handle(ArticleClassifierService $classifier): int
    {
        $this->info('Melatih model klasifikasi dari DatabaseBigdata.training_articles...');

        $result = $classifier->trainFromDatabase(! $this->option('no-cv'));

        $this->info("Selesai dalam {$result['duration_sec']} detik.");
        $this->info("Data latih: {$result['training_count']} artikel | Total dataset: {$result['total_dataset_count']} | Fitur TF-IDF: {$result['vocabulary_size']} | Kelas: {$result['classes_count']}");

        if (! empty($result['cv_metrics'])) {
            $cv = $result['cv_metrics'];
            $this->info("5-Fold CV Accuracy: {$cv['accuracy']} | Macro-F1: {$cv['macro_f1']}");
            $rows = [];
            foreach ($cv['per_class'] as $cls => $m) {
                $rows[] = [$cls, $m['precision'], $m['recall'], $m['f1'], $m['support']];
            }
            $this->table(['Kelas', 'Precision', 'Recall', 'F1-Score', 'Support'], $rows);
        }

        return self::SUCCESS;
    }
}
