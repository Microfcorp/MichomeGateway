<?php

class SimpleMqttClient
{
    private string $host;
    private int $port;
    private string $username;
    private string $password;
    private string $clientId;
    private $socket = null;

    public function __construct(
        string $host = '127.0.0.1',
        int $port = 1883,
        string $username = '',
        string $password = '',
        ?string $clientId = null
    ) {
        $this->host     = $host;
        $this->port     = $port;
        $this->username = $username;
        $this->password = $password;
        $this->clientId = $clientId ?? 'php_mqtt_' . uniqid();
    }

    /**
     * Подключение и авторизация на брокере
     */
    public function connect(int $timeout = 5): void
    {
        $this->socket = @fsockopen($this->host, $this->port, $errno, $errstr, $timeout);
        if (!$this->socket) {
            throw new RuntimeException("Ошибка TCP-подключения: {$errstr} ({$errno})");
        }

        $flags   = 0x02; // Clean Session
        $payload = $this->packStr($this->clientId);

        if ($this->username !== '') {
            $flags |= 0x80;
            $payload .= $this->packStr($this->username);
            if ($this->password !== '') {
                $flags |= 0x40;
                $payload .= $this->packStr($this->password);
            }
        }

        $varHeader = $this->packStr('MQTT') . "\x04" . chr($flags) . pack('n', 60);
        $packet    = "\x10" . $this->encodeLength(strlen($varHeader . $payload)) . $varHeader . $payload;
        fwrite($this->socket, $packet);

        $connack = fread($this->socket, 4);
        if (strlen($connack) < 4 || ord($connack[3]) !== 0) {
            $code = isset($connack[3]) ? ord($connack[3]) : -1;
            $this->closeSocket();
            throw new RuntimeException("Брокер отклонил подключение (код CONNACK: {$code})");
        }
    }

    /**
     * Чтение всех топиков по маске (например, 'aha/ST/#')
     *
     * @param string $topicFilter Маска топика
     * @param float  $duration    Время прослушивания в секундах
     * @param bool   $stripPrefix Удалять ли базовый префикс из ключей массива
     * @return array<string, string>
     */
    public function readTopics(string $topicFilter, float $duration = 1.0, bool $stripPrefix = false): array
    {
        if (!$this->socket) {
            throw new RuntimeException('Нет активного подключения к брокеру.');
        }

        stream_set_blocking($this->socket, true);

        // Отправляем SUBSCRIBE (QoS 0)
        $packetId   = pack('n', rand(1, 65535));
        $subPayload = $this->packStr($topicFilter) . "\x00";
        $subPacket  = "\x82" . $this->encodeLength(strlen($packetId . $subPayload)) . $packetId . $subPayload;
        fwrite($this->socket, $subPacket);

        // Переходим в неблокирующий режим для чтения по таймеру
        stream_set_blocking($this->socket, false);

        $prefix  = rtrim($topicFilter, '#');
        $data    = [];
        $buffer  = '';
        $endTime = microtime(true) + $duration;

        while (microtime(true) < $endTime) {
            $chunk = fread($this->socket, 8192);
            if ($chunk !== false && $chunk !== '') {
                $buffer .= $chunk;
            } else {
                usleep(20000);
            }

            while (strlen($buffer) >= 2) {
                $headerByte = ord($buffer[0]);
                $packetType = $headerByte >> 4;

                $multiplier      = 1;
                $remainingLength = 0;
                $offset          = 1;
                $hasFullLength   = false;

                while ($offset < strlen($buffer)) {
                    $digit = ord($buffer[$offset]);
                    $remainingLength += ($digit & 127) * $multiplier;
                    $offset++;
                    if (($digit & 128) === 0) {
                        $hasFullLength = true;
                        break;
                    }
                    $multiplier *= 128;
                }

                if (!$hasFullLength || strlen($buffer) < $offset + $remainingLength) {
                    break;
                }

                $body   = substr($buffer, $offset, $remainingLength);
                $buffer = substr($buffer, $offset + $remainingLength);

                // Тип 3 — входящий пакет PUBLISH
                if ($packetType === 3 && strlen($body) >= 2) {
                    $qos      = ($headerByte >> 1) & 0x03;
                    $topicLen = unpack('n', substr($body, 0, 2))[1];
                    $topic    = substr($body, 2, $topicLen);

                    $payloadStart = 2 + $topicLen + ($qos > 0 ? 2 : 0);
                    $message      = substr($body, $payloadStart);

                    $key = ($stripPrefix && $prefix !== '' && str_starts_with($topic, $prefix))
                        ? substr($topic, strlen($prefix))
                        : $topic;

                    $data[$key] = $message;
                }
            }
        }

        ksort($data);
        return $data;
    }

    /**
     * Публикация сообщения в топик (QoS 0)
     */
    public function publish(string $topic, string $message, bool $retain = false): void
    {
        if (!$this->socket) {
            throw new RuntimeException('Нет активного подключения к брокеру.');
        }

        stream_set_blocking($this->socket, true);

        $headerByte = 0x30 | ($retain ? 0x01 : 0x00);
        $body       = $this->packStr($topic) . $message;
        $packet     = chr($headerByte) . $this->encodeLength(strlen($body)) . $body;

        fwrite($this->socket, $packet);
    }

    /**
     * Корректное закрытие сессии
     */
    public function disconnect(): void
    {
        if ($this->socket) {
            @fwrite($this->socket, "\xE0\x00");
            $this->closeSocket();
        }
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    private function closeSocket(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
        $this->socket = null;
    }

    private function encodeLength(int $len): string
    {
        $out = '';
        do {
            $digit = $len % 128;
            $len   = intdiv($len, 128);
            if ($len > 0) {
                $digit |= 0x80;
            }
            $out .= chr($digit);
        } while ($len > 0);

        return $out;
    }

    private function packStr(string $str): string
    {
        return pack('n', strlen($str)) . $str;
    }
}

?>