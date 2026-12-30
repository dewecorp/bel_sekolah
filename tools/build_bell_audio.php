<?php
/**
 * Bangun audio bel per jenis: tone (sintesis) + ucapan TTS Indonesia.
 * Output: storage/audio/<slug>.wav  (22050 Hz, mono, PCM16)
 *
 * Butuh: PHP saja. TTS mp3 di-decode di browser dulu (lihat catatan di README tools).
 * Input TTS: storage/tools_tmp/<slug>.wav (hasil decode), opsional.
 */

require __DIR__ . '/gen_bell_audio.php';

const TMP_DIR = __DIR__ . '/../storage/tools_tmp';
const OUT_DIR = __DIR__ . '/../storage/audio';

/** Jenis bel: slug => [tone, durasi tone (dtk), ucapan] */
const BELLS = [
    'bel-masuk-sekolah' => [
        'tone' => 'chime', 'tone_dur' => 7.5,
        'say' => 'Selamat pagi siswa siswi. Bel masuk sekolah telah berbunyi. Mari kita mulai kegiatan belajar dengan semangat.',
    ],
    'bel-pergantian-pelajaran' => [
        'tone' => 'bell', 'tone_dur' => 6.0,
        'say' => 'Bel pergantian pelajaran telah berbunyi. Siapkan buku dan alat tulis untuk pelajaran berikutnya.',
    ],
    'bel-istirahat' => [
        'tone' => 'gong', 'tone_dur' => 9.0,
        'say' => 'Bel istirahat telah berbunyi. Waktu istirahat, silakan beristirahat dan jaga kebersihan sekolah.',
    ],
    'bel-masuk-setelah-istirahat' => [
        'tone' => 'triple', 'tone_dur' => 5.0,
        'say' => 'Waktu istirahat telah selesai. Bel masuk telah berbunyi. Silakan kembali ke kelas untuk melanjutkan pelajaran.',
    ],
    'bel-pulang' => [
        'tone' => 'big', 'tone_dur' => 7.5,
        'say' => 'Bel pulang sekolah telah berbunyi. Hati hati di jalan, sampai jumpa besok. Terima kasih.',
    ],
    'bel-upacara' => [
        'tone' => 'gong', 'tone_dur' => 8.0,
        'say' => 'Upacara segera dimulai. Silakan menuju halaman.',
    ],
];

function trim_silence(array $buf, float $thresh = 0.012): array
{
    $start = 0;
    $end = count($buf) - 1;
    while ($start < $end && abs($buf[$start]) < $thresh) $start++;
    while ($end > $start && abs($buf[$end]) < $thresh) $end--;
    // beri padding kecil
    $start = max(0, $start - 300);
    $end = min(count($buf) - 1, $end + 1500);
    return array_slice($buf, $start, $end - $start + 1);
}

function normalize(array $buf, float $target = 0.9): array
{
    $peak = 0.0;
    foreach ($buf as $s) $peak = max($peak, abs($s));
    if ($peak <= 0.0001) return $buf;
    $k = $target / $peak;
    foreach ($buf as &$s) $s *= $k;
    return $buf;
}

$only = $argv[1] ?? null;

foreach (BELLS as $slug => $cfg) {
    if ($only && $only !== $slug) continue;

    $toneBuf = [];
    tone_add($toneBuf, $cfg['tone'], 1.0);
    $toneBuf = normalize($toneBuf, 0.85);
    $toneSamples = (int) round($cfg['tone_dur'] * GEN_SR);
    if (count($toneBuf) < $toneSamples) {
        $toneBuf = array_pad($toneBuf, $toneSamples, 0.0);
    } else {
        $toneBuf = array_slice($toneBuf, 0, $toneSamples);
    }
    // fade-out 250ms agar tidak klik
    $fade = (int) (0.25 * GEN_SR);
    for ($i = 0; $i < $fade && $i < count($toneBuf); $i++) {
        $toneBuf[count($toneBuf) - 1 - $i] *= $i / $fade;
    }

    $ttsFile = TMP_DIR . '/' . $slug . '.wav';
    $tts = null;
    if (file_exists($ttsFile)) {
        $tts = wav_read($ttsFile);
        $tts = trim_silence($tts);
        $tts = normalize($tts, 0.9);
    }

    $gap = array_fill(0, (int) (0.35 * GEN_SR), 0.0);
    $out = array_merge($toneBuf, $gap, $tts ?? []);

    $dest = OUT_DIR . '/' . $slug . '.wav';
    wav_write($dest, $out);
    $dur = count($out) / GEN_SR;
    printf("%-32s %s %5.1fs  %s\n", $slug, $tts ? 'tone+tts' : 'tone    ', $dur, $dest);
}
