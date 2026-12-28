<?php

namespace App\Modules\Employees\Services;

use DomainException;

final class PrivateUploadScanner
{
    public function verify(string $contents): void
    {
        $port = env('employeeDocuments.scanPort', '');
        if ($port === '' && ENVIRONMENT !== 'production') {
            return;
        }
        $port = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw new DomainException('Configure the private upload scanner before uploading files.');
        }
        $socket = @stream_socket_client("tcp://127.0.0.1:$port", timeout: 2);
        if ($socket === false) {
            throw new DomainException('The private upload scanner is unavailable. Try again later.');
        }

        try {
            stream_set_timeout($socket, 5);
            $this->write($socket, "zINSTREAM\0");
            foreach (str_split($contents, 16384) as $chunk) {
                $this->write($socket, pack('N', strlen($chunk)) . $chunk);
            }
            $this->write($socket, pack('N', 0));
            if (stream_get_line($socket, 512, "\0") !== 'stream: OK') {
                throw new DomainException('The file did not pass private upload scanning.');
            }
        } finally {
            fclose($socket);
        }
    }

    private function write($socket, string $message): void
    {
        while ($message !== '') {
            $size = @fwrite($socket, $message);
            if ($size === false || $size === 0) {
                throw new DomainException('The private upload scanner stopped responding.');
            }
            $message = substr($message, $size);
        }
    }
}
