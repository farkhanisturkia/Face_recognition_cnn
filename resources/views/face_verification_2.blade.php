<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}"> {{-- PENTING untuk AJAX POST --}}
    @vite('resources/css/app.css')
    <title>Face Similarity Search</title>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        /* Gaya untuk kursor berkedip di terminal */
        .blinking-cursor::after {
            content: '_';
            display: inline-block;
            animation: blink 1s step-end infinite;
        }
        @keyframes blink {
            50% { opacity: 0; }
        }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    <div class="container max-w-3xl mx-auto mt-8 p-6 bg-white border-2 border-blue-500 rounded-lg shadow-lg">
        <h2 class="text-2xl font-semibold text-center text-gray-800 mb-6">Face Similarity Search with FaceNet</h2>

        {{-- Kita ubah action ke '#' dan tambahkan id --}}
        <form id="verificationForm" action="#" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="flex gap-4 mb-4">
                <input type="file" class="flex-1 p-2 border border-gray-300 rounded-lg" id="image" name="image" accept="image/*" required>
                {{-- Ganti type submit ke button, dan tambahkan id untuk menangani klik --}}
                <button type="button" id="searchButton" class="cursor-pointer px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600">Search</button>
            </div>
            <div id="validation-errors" class="text-red-500 text-sm mt-2"></div>
        </form>
    </div>

    {{-- Area hasil akan disembunyikan dan diisi oleh JavaScript setelah proses selesai --}}
    <div id="result-area" class="hidden">
        {{-- Konten hasil (Result input image) --}}
        <div id="input-result-container" class="container max-w-3xl mx-auto my-8 p-6 bg-white border-2 border-blue-500 rounded-lg shadow-lg">
            <h2 class="text-2xl font-semibold text-center text-gray-800 mb-6">Get Face Area and Embedding Result</h2>
            <div class="flex flex-col items-center max-w-md mx-auto">
                {{-- Image akan diisi via JS --}}
                <img id="result-image" src="" alt="Image Result" class="w-full max-w-xs object-contain rounded-lg border border-gray-200 mb-4">
                <div class="w-full p-4 bg-gray-50 rounded-lg border border-gray-200 max-h-48 overflow-y-auto">
                    <p id="result-embedding" class="text-sm text-gray-700"></p>
                </div>
            </div>
        </div>
        
        {{-- Konten hasil (Similar faces) --}}
        <div id="similarity-result-container" class="container max-w-3xl mx-auto my-8 p-6 bg-white border-2 border-blue-500 rounded-lg shadow-lg">
            <div id="very-similar-container" class="mb-8 hidden">
                <h5 class="text-lg font-semibold text-gray-700 mb-4">Mirip Banget (Very Similar)</h5>
                <div class="grid grid-cols-5 gap-4 p-4 bg-gray-50 rounded-lg md:grid-cols-4 sm:grid-cols-3 xs:grid-cols-2" id="very-similar-faces"></div>
            </div>

            <div id="quite-similar-container" class="mb-8 hidden">
                <h5 class="text-lg font-semibold text-gray-700 mb-4">Cukup Mirip (Quite Similar)</h5>
                <div class="grid grid-cols-5 gap-4 p-4 bg-gray-50 rounded-lg md:grid-cols-4 sm:grid-cols-3 xs:grid-cols-2" id="quite-similar-faces"></div>
            </div>

            <div id="similar-container" class="mb-8 hidden">
                <h5 class="text-lg font-semibold text-gray-700 mb-4">Mirip (Similar)</h5>
                <div class="grid grid-cols-5 gap-4 p-4 bg-gray-50 rounded-lg md:grid-cols-4 sm:grid-cols-3 xs:grid-cols-2" id="similar-faces"></div>
            </div>
            
            <p id="no-result-message" class="text-center text-gray-600 m-0 hidden">Tidak ada hasil yang ditemukan</p>
        </div>
    </div>


    <div id="embeddingModal" class="fixed inset-0 bg-black/30 flex items-center justify-center hidden z-50">
        <div class="bg-white rounded-lg p-6 max-w-lg w-full max-h-[80vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-xl font-semibold text-gray-800">Face Embedding</h3>
                <button onclick="closeModal()" class="text-gray-500 hover:text-gray-700 text-2xl">&times;</button>
            </div>
            <div id="modalContent" class="p-4 bg-gray-50 rounded-lg border border-gray-200 max-h-64 overflow-y-auto text-sm text-gray-700"></div>
        </div>
    </div>
    
    <div id="terminalModal" class="fixed inset-0 bg-black/80 flex items-center justify-center hidden z-40">
        <div class="w-full max-w-2xl bg-black text-green-400 p-6 rounded-lg shadow-lg font-mono border border-green-400">
            <div class="flex justify-between items-center mb-4">
                <h1 class="text-lg font-bold" id="modal-title">Processing Verification...</h1>
                <span id="process-status" class="text-sm">Inisialisasi</span>
            </div>
            <div id="terminal-output" class="bg-gray-800 p-4 rounded h-64 overflow-y-auto text-sm border border-gray-700">
                <p>Starting process...<span class="blinking-cursor"></span></p>
            </div>
            
            {{-- Bagian Footer Terminal (Progress Bar & Tombol Display) --}}
            <div class="mt-4 flex justify-between items-center">
                <div class="w-2/3">
                    <div class="w-full bg-gray-700 rounded-full h-2.5">
                        <div id="progress-bar" class="bg-green-500 h-2.5 rounded-full transition-all duration-500" style="width: 0%"></div>
                    </div>
                    <p id="progress-text" class="text-left mt-2 text-xs">0%</p>
                </div>
                {{-- TOMBOL BARU: Muncul hanya ketika proses COMPLETED --}}
                <button type="button" id="displayResultsButton" class="hidden cursor-pointer px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 ml-4">
                    Display Results
                </button>
            </div>
            {{-- Akhir Bagian Footer Terminal --}}
            
        </div>
    </div>

    <script>
        // Fungsi Modal Embedding (Tetap sama)
        function showModal(element) {
            const modal = document.getElementById('embeddingModal');
            const modalContent = document.getElementById('modalContent');
            const embedding = element.getAttribute('data-embedding');
            modalContent.textContent = embedding.replace(/[\[\]]/g, '');
            modal.classList.remove('hidden');
        }

        function closeModal() {
            const modal = document.getElementById('embeddingModal');
            modal.classList.add('hidden');
        }

        document.getElementById('embeddingModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // ===================================================
        // Logika Terminal & AJAX
        // ===================================================

        $(document).ready(function () {
            // Setup CSRF token
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
            
            // Elemen-elemen Terminal (Diperbarui)
            const $terminalModal = $('#terminalModal');
            const $terminalOutput = $('#terminal-output');
            const $progressBar = $('#progress-bar');
            const $progressText = $('#progress-text');
            const $searchButton = $('#searchButton');
            const $validationErrors = $('#validation-errors');
            const $processStatus = $('#process-status');
            const $displayResultsButton = $('#displayResultsButton'); // <-- Elemen baru
            const $modalTitle = $('#modal-title'); // <-- Elemen baru

            // Fungsi untuk animasi ngetik (sudah mendukung HTML)
            function typeText(element, text, callback, speed = 30) {
                let index = 0;
                // Hilangkan semua blinking-cursor sebelum memulai ngetik di elemen baru
                $terminalOutput.find('.blinking-cursor').remove();
                
                // Hapus tag HTML yang mungkin ada di teks untuk animasi ngetik, tapi simpan full text
                const fullText = text;
                const plainText = text.replace(/<\/?(strong|br|div|style)[^>]*>/g, '').replace(/\*\*([^*]+)\*\*/g, '$1');
                
                element.html(''); // Kosongkan teks awal
                function type() {
                    if (index < plainText.length) {
                        element.html(element.html() + plainText.charAt(index));
                        index++;
                        setTimeout(type, speed);
                    } else if (callback) {
                        // Setelah selesai ngetik, gunakan fullText (termasuk HTML)
                        const formattedText = fullText.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
                        element.html(formattedText);
                        callback(); 
                    }
                }
                type();
            }
            
            // Fungsi untuk mengisi hasil ke DOM (displayResults tetap sama)
            function displayResults(results) {
                const { result, verySimilar, quiteSimilar, similar } = results;
                
                // 1. Isi hasil input
                $('#result-image').attr('src', `{{ asset('storage') }}/${result.image}`);
                $('#result-embedding').text(result.embedding.replace(/[\[\]]/g, ''));
                
                // 2. Tampilkan hasil kemiripan
                const similarityContainers = {
                    'verySimilar': { container: $('#very-similar-faces'), data: verySimilar, parent: $('#very-similar-container') },
                    'quiteSimilar': { container: $('#quite-similar-faces'), data: quiteSimilar, parent: $('#quite-similar-container') },
                    'similar': { container: $('#similar-faces'), data: similar, parent: $('#similar-container') },
                };

                let totalResults = 0;
                
                $.each(similarityContainers, (key, item) => {
                    item.container.empty();
                    item.parent.addClass('hidden');
                    
                    if (item.data.length > 0) {
                        item.parent.removeClass('hidden');
                        totalResults += item.data.length;
                        
                        item.data.forEach(face => {
                            // Pastikan embedding adalah string JSON yang valid
                            const embeddingData = (typeof face.embedding === 'string') ? face.embedding : JSON.stringify(face.embedding);

                            const html = `
                                <div class="text-center">
                                    <a class="block" data-embedding='${embeddingData}' onclick="showModal(this)">
                                        <img src="{{ asset('storage') }}/${face.storage_path}" alt="Similar Face" class="cursor-pointer w-full max-w-[150px] h-auto rounded-lg border border-gray-200 object-cover hover:opacity-80">
                                    </a>
                                    <p class="mt-2 text-xs text-gray-600">File Name: ${face.storage_path.split('/').pop()}</p>
                                    <p class="text-xs text-gray-600">Similarity: ${face.similarity.toFixed(4)}</p>
                                </div>
                            `;
                            item.container.append(html);
                        });
                    }
                });

                // 3. Tampilkan/Sembunyikan pesan 'Tidak ada hasil'
                if (totalResults > 0) {
                    $('#no-result-message').addClass('hidden');
                } else {
                    $('#no-result-message').removeClass('hidden');
                }
                
                // 4. Tampilkan semua container hasil
                $('#result-area').removeClass('hidden');
                
                // Scroll ke hasil
                $('html, body').animate({
                    scrollTop: $("#result-area").offset().top
                }, 500);
            }
            
            // Fungsi utama untuk memanggil setiap langkah proses
            function runVerificationStep() {
                $searchButton.prop('disabled', true).text('Processing...');
                
                $.ajax({
                    url: "{{ route('face2.run_verification_step') }}",
                    method: 'GET',
                    success: function (response) {
                        console.log('Step Response:', response);
                        
                        const status = response.status;
                        const message = response.message;
                        const progress = response.progress;
                        
                        // Buat paragraf baru untuk pesan
                        $terminalOutput.append('<p></p>');
                        const $newP = $('#terminal-output p:last');
                        $processStatus.text(status.charAt(0).toUpperCase() + status.slice(1));

                        // Animasi ngetik
                        typeText($newP, message, function () {
                            
                            // Update UI
                            $terminalOutput.scrollTop($terminalOutput[0].scrollHeight); // Auto-scroll
                            $progressBar.css('width', `${progress}%`);
                            $progressText.text(`${Math.round(progress)}%`);

                            if (status === 'running') {
                                $newP.append('<span class="blinking-cursor"></span>');
                                // Lanjutkan proses
                                setTimeout(() => runVerificationStep(), 500);
                            } else if (status === 'completed') {
                                // JANGAN tutup modal otomatis
                                $newP.append('<span class="blinking-cursor"></span>'); // Biarkan kursor berkedip di akhir
                                $modalTitle.text('Processing Complete! ✅');
                                
                                // Simpan hasil final di data attribute tombol
                                $displayResultsButton.data('final-results', response.final_results);
                                
                                // Tampilkan tombol "Display Results"
                                $displayResultsButton.removeClass('hidden');
                                
                                // Reset tombol search, tapi tetap disabled sampai user klik Display Results
                                $searchButton.text('Search'); 
                            }
                        }, 10);
                    },
                    error: function (xhr) {
                        console.error('AJAX Step Error:', xhr);
                        $terminalOutput.find('.blinking-cursor').remove();
                        $terminalOutput.append('<p class="text-red-500"></p>');
                        typeText($('#terminal-output p:last'), `Error: ${xhr.responseJSON ? xhr.responseJSON.message : xhr.statusText}`, null);
                        
                        $searchButton.prop('disabled', false).text('Search');
                        $terminalOutput.scrollTop($terminalOutput[0].scrollHeight);
                        $processStatus.text('Error');
                        $modalTitle.text('Processing Failed ❌');
                    }
                });
            }

            // Handler tombol Search (Inisialisasi)
            $('#searchButton').click(function () {
                const form = $('#verificationForm')[0];
                const formData = new FormData(form);
                
                // Sembunyikan hasil lama dan error
                $('#result-area').addClass('hidden');
                $validationErrors.empty();
                $displayResultsButton.addClass('hidden').removeData('final-results'); // Sembunyikan tombol Display

                // 1. Kirim data form (file) untuk INISIALISASI proses
                $searchButton.prop('disabled', true).text('Uploading...');
                
                $.ajax({
                    url: "{{ route('face.verify_2') }}", 
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function (response) {
                        console.log('Initialization Success:', response); 
                        
                        if (response.status === 'initialized') {
                            // 2. Inisialisasi Terminal Modal
                            $terminalModal.removeClass('hidden');
                            $terminalOutput.html('<p></p>');
                            $progressBar.css('width', '0%');
                            $progressText.text('0%');
                            $processStatus.text('Initialized');
                            $modalTitle.text('Processing Verification...');
                            
                            // Animasi ngetik untuk pesan awal
                            typeText($('#terminal-output p:last'), response.message, function() {
                                $('#terminal-output p:last').append('<span class="blinking-cursor"></span>');
                                $terminalOutput.scrollTop($terminalOutput[0].scrollHeight);
                                // 3. Mulai proses langkah demi langkah setelah inisialisasi
                                setTimeout(() => runVerificationStep(), 1000); 
                            });
                        }
                    },
                    error: function (xhr) {
                        console.error('AJAX Initialization Error:', xhr);
                        $searchButton.prop('disabled', false).text('Search');
                        $terminalModal.addClass('hidden'); 
                        
                        if (xhr.status === 422 && xhr.responseJSON.errors) {
                            let errorsHtml = '<ul>';
                            $.each(xhr.responseJSON.errors, function(key, value) {
                                errorsHtml += '<li>' + value[0] + '</li>';
                            });
                            errorsHtml += '</ul>';
                            $validationErrors.html(errorsHtml);
                        } else {
                            $validationErrors.html('<p>Error: ' + (xhr.responseJSON ? xhr.responseJSON.message : xhr.statusText) + '</p>');
                        }
                    }
                });
            });

            // Handler baru untuk tombol Display Results (Penutup Modal)
            $displayResultsButton.click(function() {
                const finalResults = $(this).data('final-results');
                
                if (finalResults) {
                    // 1. Tutup modal terminal
                    $terminalModal.addClass('hidden');

                    // 2. Tampilkan hasil
                    displayResults(finalResults);

                    // 3. Reset UI (aktifkan tombol Search dan sembunyikan tombol Display)
                    $searchButton.prop('disabled', false).text('Search');
                    $(this).addClass('hidden').removeData('final-results');
                } else {
                    alert('Error: Data hasil tidak ditemukan. Silakan coba ulangi proses pencarian.');
                }
            });
        });
    </script>
</body>
</html>