<?php
/**
 * Generator tone bel (sintesis PHP, tanpa dependency).
 * Dipakai bersama TTS mp3 -> digabung jadi satu WAV per jenis bel.
 *
 * Tone ditulis float -1..1, 22050 Hz mono, lalu ditulis ke PCM16.
 * Setiap jenis bel memakai pola ketukan berulang + decay panjang supaya
 * terdengar lebih lama dan menarik perhatian.
 */

const GEN_SR = 22050;

/** Ketukan lonceng tunggal (logam) pada waktu $at (dtk) */
function strike_at(array &$buf, float $at, float $freq, float $amp, float $decay): void
{
    $sr = GEN_SR;
    $dur = min(5.0, $decay * 4.0);
    $start = (int) round($at * $sr);
    $n = (int) round($dur * $sr);
    for ($i = 0; $i < $n; $i++) {
        $t = $i / $sr;
        $p = $i / $n;
        $env = min(1.0, $p * 80) * exp(-$decay * $t);
        $s = sin(2 * M_PI * $freq * $t)
           + 0.55 * sin(2 * M_PI * $freq * 2.76 * $t) * exp(-$decay * 1.6 * $t)
           + 0.25 * sin(2 * M_PI * $freq * 5.40 * $t) * exp(-$decay * 3.0 * $t);
        $buf[$start + $i] = ($buf[$start + $i] ?? 0.0) + $amp * $env * $s / 1.8;
    }
}

/** Gong rendah panjang pada waktu $at (dtk) */
function gong_at(array &$buf, float $at, float $amp, float $decay = 0.55, float $base = 130.81): void
{
    $sr = GEN_SR;
    $dur = min(7.0, 1.0 / $decay * 4.5);
    $start = (int) round($at * $sr);
    $n = (int) round($dur * $sr);
    for ($i = 0; $i < $n; $i++) {
        $t = $i / $sr;
        $p = $i / $n;
        $env = min(1.0, $p * 50) * exp(-$decay * $t);
        $s = sin(2 * M_PI * $base * $t)
           + 0.5 * sin(2 * M_PI * $base * 2 * $t) * exp(-$decay * 1.2 * $t)
           + 0.3 * sin(2 * M_PI * $base * 3 * $t) * exp(-$decay * 2.0 * $t)
           + 0.2 * sin(2 * M_PI * $base * 4 * $t) * exp(-$decay * 3.0 * $t);
        $buf[$start + $i] = ($buf[$start + $i] ?? 0.0) + $amp * $env * $s / 2.0;
    }
}

/** Tambahkan pola tone jenis bel ke buffer (float, mulai dari 0). $type: bell|chime|gong|triple|big */
function tone_add(array &$buf, string $type, float $amp = 1.0): void
{
    switch ($type) {
        case 'chime':   // Bel masuk: 4 nada naik berulang (G5-D6-B6-D7)
            $notes = [783.99, 1174.66, 1975.53, 1174.66];
            for ($round = 0; $round < 3; $round++) {
                foreach ($notes as $k => $f) {
                    $at = $round * 2.4 + $k * 0.55;
                    strike_at($buf, $at, $f, 0.75 * $amp, 1.1);
                }
            }
            break;

        case 'bell':    // Pergantian pelajaran: 6 ketukan C5, tegas
            for ($i = 0; $i < 6; $i++) {
                strike_at($buf, $i * 0.75, 523.25, 0.85 * $amp, 1.0);
            }
            strike_at($buf, 4.5, 783.99, 0.5 * $amp, 1.0);
            break;

        case 'triple':  // Masuk setelah istirahat: 6 ketukan cepat E5
            for ($i = 0; $i < 6; $i++) {
                strike_at($buf, $i * 0.32, 659.25, 0.75 * $amp, 1.4);
            }
            strike_at($buf, 2.4, 987.77, 0.55 * $amp, 1.2);
            break;

        case 'gong':    // Istirahat: 2 gong rendah panjang
            gong_at($buf, 0.0, 0.95 * $amp, 0.5);
            gong_at($buf, 2.8, 0.85 * $amp, 0.5);
            gong_at($buf, 5.6, 0.75 * $amp, 0.55);
            break;

        case 'big':     // Pulang: 8 ketukan G4 + gong bawah
            for ($i = 0; $i < 8; $i++) {
                strike_at($buf, $i * 0.65, 392.0, 0.85 * $amp, 0.85);
            }
            gong_at($buf, 0.0, 0.5 * $amp, 0.45, 196.0);
            gong_at($buf, 3.0, 0.45 * $amp, 0.45, 196.0);
            break;

        default:
            for ($i = 0; $i < 3; $i++) {
                strike_at($buf, $i * 0.8, 523.25, 0.85 * $amp, 1.0);
            }
    }
}

/** Tulis buffer float ke WAV PCM16 */
function wav_write(string $path, array $buf): void
{
    $sr = GEN_SR;
    $data = '';
    foreach ($buf as $s) {
        $s = max(-1.0, min(1.0, $s));
        $data .= pack('v', (int) round($s * 32767) & 0xFFFF);
    }
    $len = strlen($data);
    $hdr = 'RIFF' . pack('V', 36 + $len) . 'WAVE' . 'fmt ' . pack('VvvVVvv', 16, 1, 1, $sr, $sr * 2, 2, 16)
         . 'data' . pack('V', $len);
    file_put_contents($path, $hdr . $data);
}

/** Gabung beberapa file WAV (semua harus PCM16 mono 22050) -> buffer float */
function wav_read(string $path): array
{
    $raw = file_get_contents($path);
    $pos = 12;
    $n = strlen($raw);
    $data = '';
    $sr = 0;
    while ($pos + 8 <= $n) {
        $id = substr($raw, $pos, 4);
        $size = unpack('V', substr($raw, $pos + 4, 4))[1];
        $body = substr($raw, $pos + 8, $size);
        if ($id === 'fmt ') {
            $f = unpack('vfmt/vch/Vrate/Vbr/valign/vbits', $body);
            $sr = $f['rate'];
            if ($f['ch'] !== 1 || $f['bits'] !== 16) {
                throw new RuntimeException("Format tidak didukung: $path");
            }
        } elseif ($id === 'data') {
            $data = $body;
        }
        $pos += 8 + $size + ($size % 2);
    }
    if ($sr !== GEN_SR) {
        throw new RuntimeException("Sample rate $sr != " . GEN_SR . " pada $path");
    }
    $out = [];
    $cnt = intdiv(strlen($data), 2);
    for ($i = 0; $i < $cnt; $i++) {
        $v = unpack('v', $data[$i * 2] . $data[$i * 2 + 1])[1];
        if ($v >= 32768) $v -= 65536;
        $out[] = $v / 32768.0;
    }
    return $out;
}

/** Decode mp3 (TTS) -> float buffer via browser WebAudio (butuh konversi di luar PHP) */
function wav_resample_to_gen(array $buf, int $fromSr): array
{
    if ($fromSr === GEN_SR) return $buf;
    $ratio = $fromSr / GEN_SR;
    $n = (int) floor(count($buf) / $ratio);
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $pos = $i * $ratio;
        $i0 = (int) floor($pos);
        $frac = $pos - $i0;
        $a = $buf[$i0] ?? 0.0;
        $b = $buf[$i0 + 1] ?? $a;
        $out[] = $a + ($b - $a) * $frac;
    }
    return $out;
}
