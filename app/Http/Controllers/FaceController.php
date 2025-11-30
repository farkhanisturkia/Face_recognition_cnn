<?php

namespace App\Http\Controllers;

use Astrotomic\DeepFace\DeepFace;
use Astrotomic\DeepFace\Enums\FaceRecognitionModel;
use Astrotomic\DeepFace\Enums\Detector;
use Astrotomic\DeepFace\Enums\Normalization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\Geometry\Factories\CircleFactory;
use App\Models\Face;
use InvalidArgumentException;

class FaceController extends Controller
{
    public function index()
    {
        return view('face_verification');
    }

    public function index2()
    {
        return view('face_verification_2');
    }

    public function verify(Request $request)
    {
        // Validasi input
        $request->validate([
            'image1' => 'required|image|max:2048', // Max 2MB
            'image2' => 'required|image|max:2048',
        ]);

        try {
            // Simpan gambar sementara ke storage
            $image1Path = $request->file('image1')->store('face_uploads', 'public');
            $image2Path = $request->file('image2')->store('face_uploads', 'public');

            // Konversi path storage ke absolute path
            $image1FullPath = storage_path('app/public/' . $image1Path);
            $image2FullPath = storage_path('app/public/' . $image2Path);

            // Buat instance DeepFace
            $deepFace = new DeepFace();

            // Panggil method verify() pada instance
            $result = $deepFace->verify(
                $image1FullPath,
                $image2FullPath,
                model_name: FaceRecognitionModel::FACENET,
                detector_backend: Detector::MTCNN,
                normalization: Normalization::FACENET
            );

            // Hapus gambar sementara
            Storage::disk('public')->delete([$image1Path, $image2Path]);

            // Return hasil ke view
            return view('face_verification', [
                'result' => $result,
                'image1' => $request->file('image1')->getClientOriginalName(),
                'image2' => $request->file('image2')->getClientOriginalName(),
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => 'Error processing images: ' . $e->getMessage()]);
        }
    }

    // Langkah-langkah untuk proses verifikasi
    private $verificationSteps = [
        "Validasi input dan pembersihan folder sementara...",
        "Ekstraksi area wajah dan embedding (FaceNet)...",
        "Menggambar kotak wajah dan titik mata...",
        "Menyimpan gambar hasil modifikasi...",
        "Mengambil semua data embedding dari database...",
        "Menghitung kemiripan (Cosine Similarity) untuk setiap wajah...",
        "Mengelompokkan hasil berdasarkan tingkat kemiripan...",
        "Proses verifikasi selesai!"
    ];

    /**
     * Endpoint AJAX untuk menjalankan setiap langkah verifikasi/pencarian.
     * Menggunakan Session untuk melacak langkah dan menyimpan data sementara.
     */
    public function runVerificationStep(Request $request)
    {
        // Pastikan proses diinisialisasi dengan data yang dibutuhkan
        if (!$request->session()->has('verification_data')) {
            // Ini bisa terjadi jika pengguna mencoba memanggil endpoint ini tanpa memulai proses
            return response()->json([
                'status' => 'error',
                'message' => 'Proses belum diinisialisasi. Silakan upload gambar terlebih dahulu.'
            ], 400);
        }

        $step = $request->session()->get('current_step', 0);

        if ($step < count($this->verificationSteps)) {
            $currentStepMessage = $this->verificationSteps[$step];
            $progress = ($step + 1) / count($this->verificationSteps) * 100;
            $status = 'running';
            $results = null;

            // Logika utama per langkah
            try {
                switch ($step) {

                    case 0:
                        // Langkah 0: Validasi dan pembersihan
                        $data = $request->session()->get('verification_data');
                        
                        // Validasi sudah dilakukan di verify2, ini hanya pembersihan
                        // Kita asumsikan file sudah di-upload dan path-nya ada di session
                        
                        // Reset folder face_uploads_modified
                        $files = Storage::disk('public')->files('face_uploads_modified');
                        Storage::disk('public')->delete($files);
                        
                        // Hapus file sementara lama jika ada
                        if ($request->session()->has('temp_image_path')) {
                            Storage::disk('public')->delete($request->session()->get('temp_image_path'));
                            $request->session()->forget('temp_image_path');
                        }

                        // Pindahkan file yang baru di-upload (dari verify2) ke temp path di storage
                        // Ambil path yang sudah disimpan di session oleh verify2
                        $request->session()->put('current_step_message', 'Mengecek input dan membersihkan file lama...');
                        break;
                    
                    case 1:
                        // Langkah 1: Ekstraksi embedding
                        $imageFullPath = $request->session()->get('verification_data')['image_full_path'];
                        $deepFace = new DeepFace();
                        $input = $deepFace->represent(
                            $imageFullPath,
                            model_name: FaceRecognitionModel::FACENET,
                            detector_backend: Detector::MTCNN,
                            normalization: Normalization::FACENET
                        );

                        if (empty($input)) {
                            throw new \Exception("Tidak ada wajah terdeteksi pada gambar yang diunggah.");
                        }

                        $data = $request->session()->get('verification_data');
                        $data['input_embedding'] = $input[0]->embedding;
                        $countEmbedding = count($input[0]->embedding);
                        $data['facial_area'] = (array) $input[0]->facial_area;
                        $request->session()->put('verification_data', $data);

                        
                        // Kustomisasi output terminal (menampilkan embedding)
                        $embeddingSnippet = implode(', ', array_slice($input[0]->embedding, 0, 5)) . '...';
                        $currentStepMessage = "Wajah ditemukan, embedding berhasil diekstrak.<br>";
                        $currentStepMessage .= "Embedding (5/$countEmbedding): <strong>[{$embeddingSnippet}]</strong>";
                        break;
                    
                    case 2:
                        // Langkah 2: Menggambar kotak wajah dan titik mata
                        $data = $request->session()->get('verification_data');
                        $imageFullPath = $data['image_full_path'];
                        $facialArea = (object) $data['facial_area'];

                        $manager = new ImageManager(new Driver());
                        $image = $manager->read($imageFullPath);

                        // Draw left eye - Hapus Type Hint `CircleFactory`
                        if (isset($facialArea->left_eye)) {
                            $image->drawCircle(
                                $facialArea->left_eye[0],
                                $facialArea->left_eye[1],
                                function ($circle) { // <-- Perbaikan: $circle TANPA Type Hint
                                    $circle->radius(5);
                                    $circle->background('red');
                                }
                            );
                        }

                        // Draw right eye - Hapus Type Hint `CircleFactory`
                        if (isset($facialArea->right_eye)) {
                            $image->drawCircle(
                                $facialArea->right_eye[0],
                                $facialArea->right_eye[1],
                                function ($circle) { // <-- Perbaikan: $circle TANPA Type Hint
                                    $circle->radius(5);
                                    $circle->background('red');
                                }
                            );
                        }

                        // Draw face area - Hapus Type Hint `RectangleFactory`
                        $image->drawRectangle(
                            $facialArea->x,
                            $facialArea->y,
                            function ($rectangle) use ($facialArea) { // <-- Perbaikan: $rectangle TANPA Type Hint
                                $rectangle->size($facialArea->w, $facialArea->h);
                                $rectangle->border('red', 2);
                            }
                        );
                        
                        // ... (Logika penyimpanan gambar selanjutnya tetap sama) ...
                        
                        $modifiedPath = 'face_uploads_modified/' . basename($data['image_path']);
                        $modifiedFullPath = storage_path('app/public/' . $modifiedPath);
                        $image->toPng()->save($modifiedFullPath);
                        Storage::disk('public')->delete($data['image_path']);
                        
                        $data['modified_image_path'] = $modifiedPath;
                        $request->session()->put('verification_data', $data);

                        // Kustomisasi output terminal (menampilkan facial area)
                        $currentStepMessage = "Visualisasi area wajah pada gambar selesai.<br>";
                        $currentStepMessage .= "Facial Area: <strong>x:{$facialArea->x}, y:{$facialArea->y}, w:{$facialArea->w}, h:{$facialArea->h}</strong>";
                        break;
                    
                    case 3:
                        // Langkah 3: Menyimpan gambar hasil modifikasi
                        // Sudah dilakukan di Langkah 3, jadi di sini hanya konfirmasi.
                        $request->session()->put('current_step_message', 'Gambar hasil modifikasi telah disimpan di ' . $request->session()->get('verification_data')['modified_image_path']);
                        break;

                    case 4:
                        // Langkah 4: Ambil semua face dari DB
                        $faces = Face::all()->toArray();
                        $data = $request->session()->get('verification_data');
                        $data['all_faces'] = $faces;
                        $request->session()->put('verification_data', $data);

                        $count = count($faces);
                        $request->session()->put('current_step_message', "Ditemukan **{$count}** data wajah di database.");
                        break;
                        
                    case 5:
                        // Langkah 5: Hitung similarity dan sort
                        $data = $request->session()->get('verification_data');
                        $inputEmbedding = $data['input_embedding'];
                        $allFaces = $data['all_faces'];
                        $similarities = [];

                        $similarityLog = "<div style='max-height: 150px; overflow-y: auto; background: #333; padding: 5px; border-radius: 3px;'>";
                        $similarityLog .= "Processing similarity for " . count($allFaces) . " faces...<br>";
                        
                        $loggedFacesCount = 0;
                        $logLimit = 5; // Batasi log untuk 5 wajah pertama dan yang sangat mirip
                        
                        foreach ($allFaces as $face) {
                            $dbEmbedding = json_decode($face['embedding'], true);
                            if (is_array($dbEmbedding)) {
                                
                                // Panggil fungsi yang sudah dimodifikasi
                                $results = $this->cosineSimilarity($inputEmbedding, $dbEmbedding);
                                $similarity = $results['similarity'];
                                
                                $similarities[] = [
                                    'face' => (object) $face,
                                    'similarity' => $similarity,
                                ];
                                
                                // Tambahkan log detail similarity (hanya beberapa baris pertama/terbaik)
                                if ($loggedFacesCount < $logLimit || $similarity >= 0.6) {
                                    $logMessage = "--- **" . basename($face['storage_path']) . "** --- Sim: " . number_format($similarity, 4) . "<br>";
                                    
                                    // Tampilkan detail rumus
                                    $logMessage .= "Rumus: DotProduct / (Mag1 * Mag2)<br>";
                                    $logMessage .= "Detail: **" . number_format($results['dotProduct'], 4) . "** / (**" . number_format($results['magnitude1'], 4) . "** * **" . number_format($results['magnitude2'], 4) . "**)<br>";
                                    $logMessage .= "Final Sim: " . number_format($similarity, 6) . "<br>";
                                    
                                    $similarityLog .= $logMessage;
                                    $loggedFacesCount++;
                                }
                            }
                        }
                        
                        $similarityLog .= "</div>";
                        
                        // ... (Sorting tetap sama)
                        usort($similarities, function ($a, $b) {
                            return $b['similarity'] <=> $a['similarity'];
                        });
                        
                        $data['similarities'] = $similarities;
                        $request->session()->put('verification_data', $data);

                        // Kustomisasi output terminal
                        $currentStepMessage = 'Perhitungan kemiripan selesai. Mengurutkan hasil...<br>' . $similarityLog;
                        break;
                        
                    case 6:
                        // Langkah 6: Kategorikan dan siapkan hasil akhir
                        $data = $request->session()->get('verification_data');
                        $similarities = $data['similarities'];
                        
                        $verySimilar = [];
                        $quiteSimilar = [];
                        $similar = [];
                        
                        $categorizationLog = "<div style='max-height: 100px; overflow-y: auto; background: #333; padding: 5px; border-radius: 3px;'>";
                        $categorizationLog .= "--- Top 5 Categorized Results ---<br>";
                        $logCount = 0;

                        foreach ($similarities as $sim) {
                            $similarity = $sim['similarity'];
                            $face = $sim['face'];
                            $face->similarity = $similarity; 

                            $category = null;

                            if ($similarity >= 0.6 && $similarity <= 1.0 && count($verySimilar) < 10) {
                                $verySimilar[] = $face;
                                $category = 'Very Similar (>=0.6)';
                            } elseif ($similarity >= 0.4 && $similarity < 0.6 && count($quiteSimilar) < 10) {
                                $quiteSimilar[] = $face;
                                $category = 'Quite Similar (0.4-0.6)';
                            } elseif ($similarity >= 0.2 && $similarity < 0.4 && count($similar) < 10) {
                                $similar[] = $face;
                                $category = 'Similar (0.2-0.4)';
                            }
                            
                            // Log hasil kategorisasi
                            if ($category !== null && $logCount < 5) {
                                $categorizationLog .= "- **" . basename($face->storage_path) . "** Sim: " . number_format($similarity, 4) . " -> " . $category . "<br>";
                                $logCount++;
                            }
                            
                            if (count($verySimilar) + count($quiteSimilar) + count($similar) >= 30) {
                                break;
                            }
                        }
                        
                        $categorizationLog .= "</div>";

                        $results = [
                            'result' => (object) [
                                'image' => $data['modified_image_path'],
                                'embedding' => json_encode($data['input_embedding']),
                            ],
                            'verySimilar' => $verySimilar,
                            'quiteSimilar' => $quiteSimilar,
                            'similar' => $similar,
                        ];

                        $request->session()->put('final_results', $results);
                        
                        $totalFound = count($verySimilar) + count($quiteSimilar) + count($similar);
                        $currentStepMessage = "Hasil ditemukan: **{$totalFound}** wajah. (max 30)<br>" . $categorizationLog;
                        $status = 'running'; // Lanjutkan ke step 8
                        break;
                        
                    case 7:
                        // Langkah 7: Proses selesai!
                        $status = 'completed';
                        // Ambil hasil akhir dari session untuk dikirim sebagai respons
                        $results = $request->session()->get('final_results');
                        // Bersihkan session data
                        $request->session()->forget(['current_step', 'verification_data', 'final_results']);

                        // Hapus file temporary yang di-upload
                        // Sudah dihapus di case 3
                        break;

                    default:
                        // Seharusnya tidak terjadi
                        $status = 'error';
                        $currentStepMessage = "Kesalahan internal pada langkah " . $step;
                        break;
                }
            } catch (\Exception $e) {
                // Tangani error
                $request->session()->forget(['current_step', 'verification_data', 'final_results']); // Bersihkan session
                return response()->json([
                    'status' => 'error',
                    'message' => 'Error di langkah ' . ($step+1) . ': ' . $e->getMessage()
                ]);
            }

            // Simpan langkah berikutnya dan kembalikan response
            $nextStep = $step + 1;
            $request->session()->put('current_step', $nextStep);

            return response()->json([
                'status' => $status,
                'message' => $currentStepMessage,
                'progress' => $progress,
                'final_results' => $status === 'completed' && $results ? $results : null // Kirim hasil final hanya saat completed
            ]);

        } else {
            // Proses selesai
            $results = $request->session()->get('final_results');
            $request->session()->forget(['current_step', 'verification_data', 'final_results']); // Bersihkan session data

            return response()->json([
                'status' => 'completed',
                'message' => $this->verificationSteps[count($this->verificationSteps) - 1],
                'progress' => 100,
                'final_results' => $results // Kirim hasil final
            ]);
        }
    }

    /**
     * Tampilkan form awal atau jalankan inisialisasi proses.
     */
    public function verify2(Request $request)
    {
        if ($request->isMethod('POST')) {
             // Validasi file
            $request->validate([
                'image' => 'required|image|max:2048', // Hanya 1 gambar input
            ]);

            try {
                // 1. Simpan gambar sementara (sementara dulu sebelum dihapus di step 3)
                $imageFile = $request->file('image');
                $imagePath = $imageFile->store('face_uploads', 'public');
                $imageFullPath = storage_path('app/public/' . $imagePath);
                
                // 2. Simpan data awal yang dibutuhkan ke session
                $request->session()->put('current_step', 0);
                $request->session()->put('verification_data', [
                    'image_path' => $imagePath,
                    'image_full_path' => $imageFullPath,
                ]);

                // 3. Kembalikan response sukses untuk memulai proses AJAX
                return response()->json([
                    'status' => 'initialized',
                    'message' => 'Memulai proses verifikasi dan menyimpan data sementara...', // Pesan kustom
                ]);

            } catch (\Exception $e) {
                // Menghapus file jika error saat inisialisasi
                if (isset($imagePath)) {
                    Storage::disk('public')->delete($imagePath);
                }
                return response()->json([
                    'status' => 'error',
                    'message' => 'Error saat inisialisasi: ' . $e->getMessage()
                ], 500);
            }
        }

        // Tampilkan view awal (GET request)
        return view('face_verification_2', [
            'result' => null,
            'verySimilar' => [],
            'quiteSimilar' => [],
            'similar' => [],
        ]);
    }

    /**
     * Menghitung Cosine Similarity antara dua vektor.
     * Mengembalikan detail perhitungan.
     */
    private function cosineSimilarity(array $vector1, array $vector2): array
    {
        // Pastikan kedua vektor memiliki panjang yang sama
        if (count($vector1) !== count($vector2)) {
            throw new InvalidArgumentException("Vektor harus memiliki panjang yang sama.");
        }
    
        // Inisialisasi variabel untuk dot product, magnitudo vektor1, dan magnitudo vektor2
        $dotProduct = 0.0;
        $magnitude1 = 0.0;
        $magnitude2 = 0.0;
    
        // Hitung dot product dan magnitudo kuadrat
        foreach ($vector1 as $i => $value) {
            $dotProduct += $value * $vector2[$i];
            $magnitude1 += $value * $value;
            $magnitude2 += $vector2[$i] * $vector2[$i];
        }
    
        // Hitung akar kuadrat dari magnitudo (Euclidean Norm)
        $magnitude1 = sqrt($magnitude1);
        $magnitude2 = sqrt($magnitude2);
    
        // Pastikan magnitudo tidak nol untuk menghindari pembagian dengan nol
        if ($magnitude1 == 0.0 || $magnitude2 == 0.0) {
            // Kita bisa mengembalikan similarity 0 atau 1 atau throw,
            // tetapi untuk FaceNet, magnitudo tidak boleh nol. Kita tetap throw.
            throw new InvalidArgumentException("Magnitudo vektor tidak boleh nol.");
        }
    
        // Hitung cosine similarity
        $cosineSimilarity = $dotProduct / ($magnitude1 * $magnitude2);
    
        // Mengembalikan detail perhitungan dalam array
        return [
            'similarity' => $cosineSimilarity,
            'dotProduct' => $dotProduct,
            'magnitude1' => $magnitude1,
            'magnitude2' => $magnitude2,
        ];
    }
}