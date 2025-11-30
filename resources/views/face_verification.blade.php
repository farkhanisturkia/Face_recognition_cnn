<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @vite('resources/css/app.css')
    <title>Face Verification</title>
</head>
<body class="bg-gray-100 font-sans">
    <div class="container max-w-3xl mx-auto mt-8 p-6 bg-white border-2 border-blue-500 rounded-lg shadow-lg">
        <h2 class="text-2xl font-semibold text-center text-gray-800 mb-6">Face Verification with FaceNet</h2>

        <!-- Form untuk upload dua gambar -->
        <form action="{{ route('face.verify') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="mb-4">
                <label for="image1" class="block text-sm font-medium text-gray-700 mb-2">Upload Image 1</label>
                <input type="file" class="w-full p-2 border border-gray-300 rounded-lg" id="image1" name="image1" accept="image/*" required>
            </div>
            <div class="mb-4">
                <label for="image2" class="block text-sm font-medium text-gray-700 mb-2">Upload Image 2</label>
                <input type="file" class="w-full p-2 border border-gray-300 rounded-lg" id="image2" name="image2" accept="image/*" required>
            </div>
            <button type="submit" class="w-full px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600">Verify Faces</button>
        </form>

        <!-- Tampilkan error jika ada -->
        @if ($errors->any())
            <div class="text-red-500 text-sm mt-4">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Tampilkan hasil verifikasi -->
        @if (isset($result))
            <div class="mt-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
                <h4 class="text-lg font-semibold text-gray-700 mb-4">Verification Result</h4>
                <p class="text-sm text-gray-600"><strong>Image 1:</strong> {{ $image1 }}</p>
                <p class="text-sm text-gray-600"><strong>Image 2:</strong> {{ $image2 }}</p>
                <p class="text-sm text-gray-600"><strong>Is Same Person:</strong> {{ $result->verified ? 'Yes' : 'No' }}</p>
                <p class="text-sm text-gray-600"><strong>Distance:</strong> {{ number_format($result->distance, 4) }} (lower is more similar)</p>
                <p class="text-sm text-gray-600"><strong>Threshold:</strong> {{ number_format($result->threshold, 4) }}</p>
            </div>
            <div class="mt-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
                <h4 class="text-lg font-semibold text-gray-700 mb-4">Distance Visualization</h4>
                <canvas id="distanceChart"></canvas>
            </div>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
            <script>
                const ctx = document.getElementById('distanceChart').getContext('2d');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: ['Distance', 'Threshold'],
                        datasets: [{
                            label: 'FaceNet Metrics',
                            data: [{{ $result->distance }}, {{ $result->threshold }}],
                            backgroundColor: ['#4CAF50', '#FFC107'],
                            borderColor: ['#388E3C', '#FFA000'],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        scales: {
                            y: { beginAtZero: true, max: 1 }
                        }
                    }
                });
            </script>
        @endif
    </div>
</body>
</html>