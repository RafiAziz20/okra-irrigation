<div wire:poll.5s="refreshDashboardData" class="space-y-6">
    {{-- Header & Status Koneksi Gateway / MQTT --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl md:text-2xl font-bold text-slate-900">
                    Dashboard Irigasi Presisi Okra
                </h1>
                <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-800">
                    Node: {{ $deviceId }}
                </span>
            </div>
            <p class="text-sm text-slate-600 mt-1">
                {{ $locationLabel }} &bull; Pembaruan terakhir: <span class="font-medium text-slate-800">{{ $lastUpdate }}</span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- Status Wi-Fi (sementara tetap membaca variabel $loraOnline agar backend tidak rusak) --}}
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold {{ $loraOnline ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                <span class="w-2 h-2 rounded-full {{ $loraOnline ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                Wi-Fi: {{ $loraOnline ? 'Terhubung' : 'Terputus' }}
            </span>

            {{-- Status MQTT --}}
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold {{ $mqttConnected ? 'bg-sky-50 text-sky-700 border border-sky-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                <span class="w-2 h-2 rounded-full {{ $mqttConnected ? 'bg-sky-500' : 'bg-amber-500' }}"></span>
                MQTT: {{ $mqttConnected ? 'Terhubung' : 'Terputus' }}
            </span>

            {{-- RSSI Wi-Fi --}}
            <span class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                Wi-Fi RSSI: {{ $rssi }} dBm
            </span>

            {{-- Tombol Refresh Manual --}}
            <button
                type="button"
                wire:click="refreshDashboardData"
                class="inline-flex items-center px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white hover:bg-slate-800 transition cursor-pointer"
            >
                Refresh Data
            </button>
        </div>
    </div>

    {{-- 4 Kartu Sensor Utama --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- Kelembapan Tanah & Per Kelompok (moisture_1 - moisture_4) --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kelembapan Tanah</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-slate-900">{{ number_format($soilMoisture, 1) }}%</span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-blue-50 text-blue-700">{{ $moistureLabel }}</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-1.5 text-[11px] text-slate-600">
                <div class="px-2 py-1 rounded bg-slate-50 border border-slate-200 flex justify-between">
                    <span>M1:</span>
                    <strong class="text-slate-800">{{ $moisture1 !== null ? number_format($moisture1, 1) . '%' : '-' }}</strong>
                </div>
                <div class="px-2 py-1 rounded bg-slate-50 border border-slate-200 flex justify-between">
                    <span>M2:</span>
                    <strong class="text-slate-800">{{ $moisture2 !== null ? number_format($moisture2, 1) . '%' : '-' }}</strong>
                </div>
                <div class="px-2 py-1 rounded bg-slate-50 border border-slate-200 flex justify-between">
                    <span>M3:</span>
                    <strong class="text-slate-800">{{ $moisture3 !== null ? number_format($moisture3, 1) . '%' : '-' }}</strong>
                </div>
                <div class="px-2 py-1 rounded bg-slate-50 border border-slate-200 flex justify-between">
                    <span>M4:</span>
                    <strong class="text-slate-800">{{ $moisture4 !== null ? number_format($moisture4, 1) . '%' : '-' }}</strong>
                </div>
            </div>
        </div>

        {{-- Intensitas Cahaya --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Intensitas Cahaya</div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-3xl font-bold text-slate-900">{{ number_format($lightIntensity) }} <span class="text-base font-semibold text-slate-500">lux</span></span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-amber-50 text-amber-700">{{ $lightLabel }}</span>
            </div>
            <p class="text-xs text-slate-500 mt-2">Sensor BH1750 &bull; Input Fuzzy (satuan lux)</p>
        </div>

        {{-- pH Tanah --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">pH Tanah</div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-3xl font-bold text-slate-900">{{ number_format($soilPh, 2) }}</span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">Acuan Okra 6.0–6.8</span>
            </div>
            <p class="text-xs text-slate-500 mt-2">Skala pH 0–14 &bull; Monitoring kondisi media tanam</p>
        </div>

        {{-- Flowmeter & Akumulasi Air --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Debit &amp; Air Hari Ini</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-slate-900">{{ number_format($totalVolumeTodayL, 2) }} L</span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-cyan-50 text-cyan-700">{{ number_format($flowRateLpm, 2) }} L/mnt</span>
            </div>
            <p class="text-xs text-slate-500 mt-2">Akumulasi volume penyiraman hari ini</p>
        </div>
    </div>

    {{-- Panel Fuzzy Mamdani & Status Aktuator --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {{-- Keputusan Logika Fuzzy Mamdani --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-slate-900">Inferensi Logika Fuzzy Mamdani</h2>
                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700">
                        Output Fuzzy: {{ $fuzzyOutput !== null ? number_format($fuzzyOutput, 1) . ' / 255 (' . $fuzzyOutputLabel . ')' : '-' }}
                    </span>
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-700">
                        Durasi: {{ $fuzzyDurationSec }} dtk
                    </span>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500">Linguistik Kelembapan</div>
                    <div class="font-semibold text-slate-800 mt-0.5">{{ $moistureLabel }}</div>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500">Linguistik Cahaya</div>
                    <div class="font-semibold text-slate-800 mt-0.5">{{ $lightLabel }}</div>
                </div>
            </div>
            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-sm">
                <div class="text-xs text-slate-500">Aturan / Rule Aktif</div>
                <div class="font-mono text-xs sm:text-sm font-semibold text-slate-900 mt-0.5">{{ $activeRule }}</div>
            </div>
        </div>

        {{-- Status Aktuator & Failsafe --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-slate-900">Status Aktuator &amp; Failsafe</h2>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-800">
                    Mode: {{ $controlMode }}
                </span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                <div class="p-3 rounded-lg border {{ $pumpOn ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200' }}">
                    <div class="text-xs text-slate-500">Pompa Air</div>
                    <div class="font-bold mt-0.5 {{ $pumpOn ? 'text-emerald-700' : 'text-slate-700' }}">
                        {{ $pumpOn ? 'MENYALA' : 'MATI' }}
                    </div>
                </div>
                <div class="p-3 rounded-lg border {{ $valveOn ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200' }}">
                    <div class="text-xs text-slate-500">Solenoid Valve</div>
                    <div class="font-bold mt-0.5 {{ $valveOn ? 'text-emerald-700' : 'text-slate-700' }}">
                        {{ $valveOn ? 'TERBUKA' : 'TERTUTUP' }}
                    </div>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500">Sisa Waktu</div>
                    <div class="font-bold text-slate-900 mt-0.5">{{ $remainingSec }} dtk</div>
                </div>
                <div class="p-3 rounded-lg border {{ $failsafeState === 'OK' ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                    <div class="text-xs text-slate-500">Failsafe</div>
                    <div class="font-bold mt-0.5 {{ $failsafeState === 'OK' ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ $failsafeState }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Panel Analitik Prediksi Machine Learning --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Analitik Prediksi Machine Learning</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Perbandingan kebutuhan air &amp; proyeksi kelembapan tanah untuk <span class="font-medium text-slate-700">{{ $deviceId }}</span>
                </p>
            </div>
            @if ($latestPrediction)
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $latestPrediction['status'] === 'ready' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    Status ML: {{ $latestPrediction['status'] }}
                </span>
            @endif
        </div>

        @if ($latestPrediction && $latestPrediction['status'] === 'ready')
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                {{-- Prediksi Kebutuhan Air --}}
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-sky-700">Prediksi Kebutuhan Air</span>
                        <span class="font-mono text-xs text-slate-500">{{ $latestPrediction['model_version'] }}</span>
                    </div>

                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-bold text-slate-900">{{ $latestPrediction['predicted_water_liters'] }}</span>
                        <span class="text-xs font-semibold px-2.5 py-1 rounded bg-sky-100 text-sky-800">
                            Durasi ML: {{ $latestPrediction['predicted_duration_sec'] }}
                        </span>
                    </div>

                    <div class="pt-2 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                        <span>Output Fuzzy: <strong class="text-slate-900">{{ $latestPrediction['fuzzy_output'] }}</strong> &bull; Durasi Fuzzy: <strong class="text-slate-900">{{ $latestPrediction['fuzzy_duration_sec'] }}</strong></span>
                        <span>Update: <strong class="text-slate-800">{{ $latestPrediction['predicted_at'] }}</strong></span>
                    </div>
                </div>

                {{-- Prediksi Penurunan Kelembapan Tanah --}}
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-indigo-700">Prediksi Kelembapan Tanah</span>
                        <span class="text-xs font-medium px-2 py-0.5 rounded bg-indigo-100 text-indigo-800">
                            Horizon {{ $latestPrediction['horizon_minutes'] }} mnt
                        </span>
                    </div>

                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-bold text-slate-900">{{ $latestPrediction['predicted_soil_moisture'] }}</span>
                        <span class="text-xs font-semibold px-2.5 py-1 rounded {{ str_starts_with($latestPrediction['moisture_drop_pct'], '-') ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            Drop: {{ $latestPrediction['moisture_drop_pct'] }}
                        </span>
                    </div>

                    <div class="pt-2 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600">
                        <span>Kelembapan Saat Ini: <strong class="text-slate-900">{{ number_format($soilMoisture, 1) }}%</strong></span>
                        <span>Target Waktu: <strong class="text-slate-800">{{ $latestPrediction['target_time'] }}</strong></span>
                    </div>
                </div>
            </div>
        @else
            <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 text-sm text-slate-600">
                Prediksi Machine Learning belum tersedia atau masih menunggu data historis
                @if ($latestPrediction)
                    (<span class="font-semibold text-slate-800">{{ $latestPrediction['status'] }}</span> &bull; {{ $latestPrediction['predicted_at'] }}).
                @else
                    (belum ada baris di tabel <code class="text-xs font-mono">ml_predictions</code>).
                @endif
            </div>
        @endif
    </div>

    {{-- Tabel Riwayat Penyiraman --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-bold text-slate-900">Riwayat Penyiraman Terbaru</h2>
            <span class="text-xs text-slate-500">10 catatan terakhir</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Mode</th>
                        <th class="px-4 py-3">Kelembapan Awal</th>
                        <th class="px-4 py-3">Cahaya Awal</th>
                        <th class="px-4 py-3">Durasi</th>
                        <th class="px-4 py-3">Volume</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($recentIrrigations as $row)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ $row['time'] }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 text-xs font-semibold rounded {{ $row['mode'] === 'AUTO' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $row['mode'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['moisture'] }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['light'] }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['duration'] }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $row['volume'] }}</td>
                            <td class="px-4 py-3 text-emerald-700 font-medium">{{ $row['status'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-slate-500">
                                Belum ada data riwayat penyiraman di database.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
