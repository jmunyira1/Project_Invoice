<?php

namespace App\Libraries;

use CodeIgniter\Email\Email;

/**
 * Writes emails to the log instead of sending them, for development: set
 * email.protocol = log in .env, and read them in writable/logs.
 */
class LogEmail extends Email
{
    public function send($autoClear = true)
    {
        log_message('info', "Email (not sent, email.protocol is 'log')\nTo: {to}\nSubject: {subject}{attached}\n\n{body}", [
            'to'      => implode(', ', (array) ($this->recipients ?? [])),
            'subject' => (string) ($this->tmpArchive['subject'] ?? ''),
            'attached' => implode('', array_map(static fn (array $file): string => "\nAttached: " . ($file['name'][1] ?? $file['name'][0]), $this->attachments)),
            'body'    => trim(strip_tags((string) preg_replace('~<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>~is', '$2: $1', $this->body))),
        ]);

        if ($autoClear) {
            $this->clear();
        }

        return true;
    }
}
