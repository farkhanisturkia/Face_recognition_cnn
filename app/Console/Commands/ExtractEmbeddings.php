<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Astrotomic\DeepFace\DeepFace;
use App\Models\Face;
use Illuminate\Support\Facades\Storage;
use Astrotomic\DeepFace\Enums\FaceRecognitionModel;

class ExtractEmbeddings extends Command
{
    protected $signature = 'faces:extract {folder}';

    protected $description = 'Extract embeddings from dataset folder and save to DB';

    public function handle()
    {
        $folder = $this->argument('folder');
        $files = Storage::disk('public')->files($folder);

        $deepFace = new DeepFace();

        foreach ($files as $file) {
            $fullPath = storage_path('app/public/' . $file);
            try {
                $result = $deepFace->represent(
                    $fullPath,
                    model_name: FaceRecognitionModel::FACENET,
                    detector_backend: Detector::MTCNN,
                    normalization: Normalization::FACENET
                );
                $embedding = $result[0]->embedding;

                Face::updateOrCreate(
                    ['storage_path' => $file],
                    ['embedding' => json_encode($embedding)]
                );

                $this->info("Processed: $file, Embedding length: " . count($embedding));
            } catch (\Exception $e) {
                $this->error("Failed to process $file: " . $e->getMessage());
            }
        }

        $this->info('Embeddings extracted successfully!');
    }
}