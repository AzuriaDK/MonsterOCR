<?php
// Aflæsning af dåsetap-kode med Gemini.
declare(strict_types=1);

const OCR_PROMPT = <<<TXT
Du ser et foto af en tap (ring-pull) fra en drikkevaredåse. På tappen er der graveret en kode, typisk 2 linjer med 6 tegn hver (store bogstaver A-Z og cifre 0-9), fx "C7WN5P" og "CWRM9N". Læs koden præcist, tegn for tegn. Ignorer tal præget i selve dåselåget (fx "213" eller "86") – kun den graverede tekst i ovalen på tappen.
Vær omhyggelig med lignende tegn: 0/O/D/Q, 1/I/L/T, 5/S, 8/B, 2/Z, 6/G, 7/T, 4/A, V/W/Y, M/N/H. Billedet kan være spejlet, roteret eller uskarpt.
Svar kun med JSON: {"line1":"...","line2":"...","confidence":"high|medium|low","unsure":"kort dansk note om usikre tegn, ellers tom streng"}. Hvis der ikke er en læsbar kode, brug tomme strenge, confidence "low", og forklar i unsure.
TXT;

/**
 * @return array{line1:string,line2:string,code:string,confidence:string,unsure:string,model:string,ms:int}
 * @throws RuntimeException med en dansk fejlbesked
 */
function gemini_read(string $imageBytes, string $mime): array {
    $key = api_key();
    if ($key === '') throw new RuntimeException('Der er ikke sat en Gemini API-nøgle. Indsæt den under Indstillinger i Admin.');
    $model = model();

    $body = [
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['text' => OCR_PROMPT],
                ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($imageBytes)]],
            ],
        ]],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'responseSchema' => [
                'type' => 'OBJECT',
                'properties' => [
                    'line1' => ['type' => 'STRING'],
                    'line2' => ['type' => 'STRING'],
                    'confidence' => ['type' => 'STRING', 'enum' => ['high', 'medium', 'low']],
                    'unsure' => ['type' => 'STRING'],
                ],
                'required' => ['line1', 'line2', 'confidence', 'unsure'],
            ],
        ],
    ];

    $t0 = microtime(true);
    $res = gemini_call($key, $model, $body);
    $ms = (int)round((microtime(true) - $t0) * 1000);

    $text = '';
    foreach (($res['candidates'][0]['content']['parts'] ?? []) as $p) {
        if (isset($p['text']) && empty($p['thought'])) $text .= $p['text'];
    }
    if ($text === '') {
        $why = $res['candidates'][0]['finishReason'] ?? ($res['promptFeedback']['blockReason'] ?? 'tomt svar');
        throw new RuntimeException('Gemini gav intet svar (' . $why . ').');
    }
    $text = trim(preg_replace('/^```(?:json)?|```$/m', '', $text));
    $j = json_decode($text, true);
    if (!is_array($j)) throw new RuntimeException('Gemini svarede ikke med gyldig JSON.');

    $l1 = norm_code((string)($j['line1'] ?? ''));
    $l2 = norm_code((string)($j['line2'] ?? ''));
    $conf = in_array($j['confidence'] ?? '', ['high', 'medium', 'low'], true) ? $j['confidence'] : 'medium';
    return [
        'line1' => $l1,
        'line2' => $l2,
        'code' => $l1 . $l2,
        'confidence' => $conf,
        'unsure' => mb_substr((string)($j['unsure'] ?? ''), 0, 300),
        'model' => $model,
        'ms' => $ms,
    ];
}

/** Sender et kald til Gemini og returnerer det afkodede svar. Kaster RuntimeException med dansk besked. */
function gemini_call(string $key, string $model, array $body): array {
    $base = getenv('GEMINI_BASE') ?: 'https://generativelanguage.googleapis.com';
    $url = rtrim($base, '/') . '/v1beta/models/' . rawurlencode($model) . ':generateContent';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) throw new RuntimeException('Kunne ikke kontakte Gemini: ' . $err);
    $res = json_decode((string)$raw, true);
    if ($status !== 200) {
        $msg = $res['error']['message'] ?? ('HTTP ' . $status);
        if ($status === 429) throw new RuntimeException('Gemini-kvoten er brugt op lige nu. Vent lidt og prøv igen. (' . $msg . ')');
        if ($status === 401 || $status === 403) throw new RuntimeException('Gemini afviste nøglen. (' . $msg . ')');
        if ($status === 400) throw new RuntimeException('Gemini afviste kaldet – tjek API-nøgle og modelnavn. (' . $msg . ')');
        if ($status === 404) throw new RuntimeException('Modellen "' . $model . '" findes ikke eller er ikke tilgængelig for nøglen. (' . $msg . ')');
        throw new RuntimeException('Gemini-fejl (HTTP ' . $status . '): ' . $msg);
    }
    if (!is_array($res)) throw new RuntimeException('Gemini svarede ikke med gyldig JSON.');
    return $res;
}

/** Lille testkald: virker nøglen sammen med modellen? @return array{ok:bool,ms:int,reply:string} */
function gemini_ping(string $key, string $model): array {
    $t0 = microtime(true);
    $res = gemini_call($key, $model, ['contents' => [['role' => 'user', 'parts' => [['text' => 'Svar kun med ordet OK.']]]]]);
    $reply = '';
    foreach (($res['candidates'][0]['content']['parts'] ?? []) as $p) {
        if (isset($p['text']) && empty($p['thought'])) $reply .= $p['text'];
    }
    return ['ok' => true, 'ms' => (int)round((microtime(true) - $t0) * 1000), 'reply' => mb_substr(trim($reply), 0, 60)];
}

/** Fjerner mellemrum, linjeskift og usynlige tegn, der ofte følger med, når en nøgle kopieres. */
function clean_key(string $k): string {
    return (string)preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $k);
}

/** Grundlæggende kontrol af en API-nøgle: ingen mellemrum/linjeskift, fornuftig længde. */
function valid_key(string $k): bool {
    return (bool)preg_match('/^[\x21-\x7E]{10,300}$/', $k);
}

/** Læs og valider et uploadet billede. @return array{0:string,1:string} [bytes, mime] */
function read_upload(string $field = 'image'): array {
    if (empty($_FILES[$field]) || !is_uploaded_file($_FILES[$field]['tmp_name'])) {
        throw new RuntimeException('Der kom intet billede med.');
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload fejlede (kode ' . $f['error'] . ').');
    if ($f['size'] > MAX_UPLOAD_BYTES) throw new RuntimeException('Billedet er for stort (max 8 MB).');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    $ok = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];
    if (!in_array($mime, $ok, true)) throw new RuntimeException('Filtypen understøttes ikke (' . $mime . '). Brug JPG, PNG, WebP eller HEIC.');
    return [file_get_contents($f['tmp_name']), $mime];
}
