<?php
/**
 * ReadAloudClient – PHP client for the Read Aloud REST API.
 *
 * Copy this one file into any PHP application.
 *
 *   require 'ReadAloudClient.php';
 *   $tts = new ReadAloudClient('http://127.0.0.1:5000', 'optional-api-key');
 *
 *   $wav = $tts->speak('What is the capital of India?', 'en-US');  // WAV bytes
 *   $tts->streamAudio('What is 2 + 2?', 'en-US');                  // send to browser
 *   $voices = $tts->voices();                                       // languages + voice styles
 */
class ReadAloudClient
{
    private string $baseUrl;
    private string $apiKey;
    private int $timeout;

    public function __construct(string $baseUrl = 'http://127.0.0.1:5000', string $apiKey = '', int $timeout = 30)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey  = $apiKey;
        $this->timeout = $timeout;
    }

    /**
     * Convert text (plain or HTML) to speech.
     *
     * @param string      $text  The question text.
     * @param string      $lang  Language code, e.g. en-US, en-IN, ta-IN, hi-IN.
     * @param int         $rate  Speed from -10 (slow) to 10 (fast); 0 is normal.
     * @param string|null $voice Optional voice style: m1-m7 (male) or f1-f5 (female).
     * @return string WAV audio bytes.
     * @throws RuntimeException When the API is unreachable or returns an error.
     */
    public function speak(string $text, string $lang = 'en-US', int $rate = 0, ?string $voice = null): string
    {
        $body = ['text' => $text, 'lang' => $lang, 'rate' => $rate];
        if ($voice) {
            $body['voice'] = $voice;
        }
        return $this->request('POST', '/api/speak', $body);
    }

    /** Supported languages and voice styles: ['languages' => [...], 'styles' => [...]]. */
    public function voices(): array
    {
        return json_decode($this->request('GET', '/api/voices'), true) ?: [];
    }

    /**
     * Speak the text and send the audio straight to the browser,
     * so an <audio src="..."> tag can point at your PHP page.
     */
    public function streamAudio(string $text, string $lang = 'en-US', int $rate = 0, ?string $voice = null): void
    {
        try {
            $wav = $this->speak($text, $lang, $rate, $voice);
        } catch (RuntimeException $e) {
            http_response_code(502);
            header('Content-Type: application/json');
            echo json_encode(['error' => $e->getMessage()]);
            return;
        }
        header('Content-Type: audio/wav');
        header('Content-Length: ' . strlen($wav));
        header('Cache-Control: private, max-age=86400');
        echo $wav;
    }

    private function request(string $method, string $path, ?array $body = null): string
    {
        $headers = ['Accept: */*'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CUSTOMREQUEST  => $method,
        ]);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);

        if ($response === false) {
            throw new RuntimeException("Read Aloud API is unreachable at {$this->baseUrl} ($err)");
        }
        if ($status >= 400) {
            $msg = json_decode($response, true)['error'] ?? "HTTP $status";
            throw new RuntimeException("Read Aloud API error: $msg");
        }
        return $response;
    }
}
