<?php

/**
 * Asks the Maraqa Mail platform for the identities of one mailbox.
 *
 * The request is signed with the shared secret (docs/roundcube-api.md in the platform). The answer
 * is read as if a stranger had sent it: limited in size, checked field by field, refused as a whole
 * when one of them is not right.
 */
class maraqa_identity_client
{
    const CONNECT_TIMEOUT = 2;
    const TIMEOUT         = 4;
    const MAX_BYTES       = 1048576;

    /** The length of Roundcube's name and organization columns. */
    const MAX_TEXT = 128;

    private $url;
    private $secret;

    /**
     * @param string $url    Full address of the platform's endpoint
     * @param string $secret Shared secret, used as text
     */
    public function __construct($url, $secret)
    {
        $this->url    = rtrim($url, '/');
        $this->secret = $secret;

        $parts  = (array) parse_url($this->url) + ['scheme' => '', 'host' => '', 'path' => ''];
        $scheme = strtolower($parts['scheme']);
        $local  = in_array($parts['host'], ['127.0.0.1', 'localhost'], true);

        if ($parts['host'] === '' || $parts['path'] === '' || isset($parts['query'])
            || ($scheme !== 'https' && !($scheme === 'http' && $local))
        ) {
            throw new RuntimeException('maraqa_identity_manager_url must be a full https address without a query');
        }
    }

    /**
     * @param string $mailbox Address in lower case
     *
     * @return array ['managed' => false] or
     *               ['managed' => true, 'locked' => bool, 'identities' => [locale, name, organization, html, hash][]],
     *               the default identity first
     *
     * @throws RuntimeException When there is no answer to rely on. Its code is the HTTP status of a refusal
     */
    public function pull($mailbox)
    {
        $body    = json_encode(['mailbox' => $mailbox]);
        $headers = $this->sign($body, (string) time(), bin2hex(random_bytes(16)));

        list($status, $answer) = $this->has_curl() ? $this->send_curl($body, $headers) : $this->send_guzzle($body, $headers);

        if ($status !== 200) {
            throw new RuntimeException("The platform answered $status", $status);
        }

        return $this->read($answer, $mailbox);
    }

    /**
     * The headers that prove who is asking.
     *
     * @return array Name => value
     */
    public function sign($body, $timestamp, $nonce)
    {
        $signed = implode("\n", ['POST', parse_url($this->url, PHP_URL_PATH), $timestamp, $nonce, hash('sha256', $body)]);

        return [
            'Content-Type'       => 'application/json',
            'Accept'             => 'application/json',
            'X-Maraqa-Timestamp' => $timestamp,
            'X-Maraqa-Nonce'     => $nonce,
            'X-Maraqa-Signature' => hash_hmac('sha256', $signed, $this->secret),
        ];
    }

    /**
     * Checks the answer and keeps only what is used of it.
     *
     * @return array See pull()
     */
    public function read($answer, $mailbox)
    {
        $data = json_decode($answer, true, 8);

        if (!is_array($data) || !isset($data['managed']) || !is_bool($data['managed'])) {
            throw new RuntimeException('The platform sent something that is not an answer');
        }

        if (!$data['managed']) {
            return ['managed' => false];
        }

        if (!isset($data['locked']) || !is_bool($data['locked'])) {
            throw $this->invalid('locked');
        }

        if (empty($data['identities']) || !is_array($data['identities']) || count($data['identities']) > 5) {
            throw $this->invalid('identities');
        }

        $identities = [];
        $default    = null;

        foreach ($data['identities'] as $identity) {
            $locale = $this->text($identity, 'locale');
            $html   = $this->text($identity, 'html');

            if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/D', $locale) || isset($identities[$locale])) {
                throw $this->invalid('locale');
            }

            // Another mailbox's identity must never end up here.
            if (mb_strtolower($this->text($identity, 'email')) !== $mailbox) {
                throw $this->invalid('email');
            }

            if (trim($html) === '') {
                throw $this->invalid('html');
            }

            if (!hash_equals(hash('sha256', $html), $this->text($identity, 'hash'))) {
                throw $this->invalid('hash');
            }

            if (!isset($identity['is_default']) || !is_bool($identity['is_default'])
                || ($identity['is_default'] && $default !== null)
            ) {
                throw $this->invalid('is_default');
            }

            if ($identity['is_default']) {
                $default = $locale;
            }

            $identities[$locale] = [
                'locale'       => $locale,
                'name'         => $this->line($identity, 'name'),
                'organization' => $this->line($identity, 'organization'),
                'html'         => $html,
                'hash'         => $identity['hash'],
            ];

            if ($identities[$locale]['name'] === '') {
                throw $this->invalid('name');
            }
        }

        if ($default === null) {
            throw $this->invalid('is_default');
        }

        return [
            'managed'    => true,
            'locked'     => $data['locked'],
            'identities' => array_values([$default => $identities[$default]] + $identities),
        ];
    }

    /**
     * Roundcube works without curl, so it may be missing.
     */
    protected function has_curl()
    {
        return function_exists('curl_init');
    }

    /**
     * @return array [status, body]
     */
    private function send_curl($body, $headers)
    {
        $lines  = [];
        $answer = '';

        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }

        $curl = curl_init($this->url);

        curl_setopt_array($curl, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $lines,
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_WRITEFUNCTION  => function ($curl, $chunk) use (&$answer) {
                    $answer .= $chunk;

                    // Anything but the length of the chunk ends the transfer.
                    return strlen($answer) > self::MAX_BYTES ? 0 : strlen($chunk);
                },
        ]);

        $done   = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error  = curl_error($curl);

        if (strlen($answer) > self::MAX_BYTES) {
            throw new RuntimeException('The answer is too large');
        }

        if (!$done) {
            throw new RuntimeException("No answer: $error");
        }

        return [$status, $answer];
    }

    /**
     * Roundcube's own HTTP client, for a PHP without curl.
     *
     * @return array [status, body]
     */
    private function send_guzzle($body, $headers)
    {
        $end    = microtime(true) + self::TIMEOUT;
        $answer = '';

        $response = rcube::get_instance()->get_http_client([
                'connect_timeout' => self::CONNECT_TIMEOUT,
                'timeout'         => self::TIMEOUT,
                'read_timeout'    => self::TIMEOUT,
                'verify'          => true,
                'allow_redirects' => false,
                'http_errors'     => false,
                'stream'          => true,
        ])->request('POST', $this->url, ['headers' => $headers, 'body' => $body]);

        $stream = $response->getBody();

        while (!$stream->eof()) {
            $answer .= $stream->read(8192);

            if (strlen($answer) > self::MAX_BYTES) {
                throw new RuntimeException('The answer is too large');
            }

            if (microtime(true) > $end) {
                throw new RuntimeException('No answer: too slow');
            }
        }

        return [$response->getStatusCode(), $answer];
    }

    /**
     * A field that must be text.
     */
    private function text($identity, $field)
    {
        if (!is_array($identity) || !isset($identity[$field]) || !is_string($identity[$field])) {
            throw $this->invalid($field);
        }

        return $identity[$field];
    }

    /**
     * Text that fits one header line of a message, cut to what the database holds.
     */
    private function line($identity, $field)
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $this->text($identity, $field)));

        return trim(mb_substr($text, 0, self::MAX_TEXT));
    }

    private function invalid($field)
    {
        return new RuntimeException("The platform sent an answer with a wrong \"$field\"");
    }
}
