<?php

declare(strict_types=1);
/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

namespace OxidEsales\EshopCommunity\Tests\Unit\Core\Email\Fixtures;

use PHPMailer\PHPMailer\SMTP;

/**
 * SMTP connection without a server. Only the socket is replaced: PHPMailer's own SMTP commands
 * (MAIL FROM, RCPT TO, DATA with its dot-stuffing and line splitting, RSET, QUIT) run unchanged,
 * client_send() records the bytes they write and get_lines() answers like a server that accepts
 * everything, or rejects the sender when $rejectSender is set. The connection handshake (connect,
 * EHLO) is skipped. client_send() and get_lines() have the same signatures in PHPMailer 6 and 7.
 */
class RecordingSmtp extends SMTP
{
    /** @var string every byte PHPMailer sent, in order */
    public $wire = '';

    /** @var bool */
    public $rejectSender = false;

    /** @var string */
    private $lastCommand = '';

    public function connected()
    {
        return true;
    }

    public function hello($host = '')
    {
        return true;
    }

    public function close()
    {
    }

    public function client_send($data, $command = '')
    {
        $this->wire .= $data;
        $this->lastCommand = $command;

        return strlen($data);
    }

    protected function get_lines()
    {
        if ($this->lastCommand === 'MAIL FROM' && $this->rejectSender) {
            return "550 5.7.1 rejected by test\r\n";
        }
        if ($this->lastCommand === 'DATA') {
            return "354 End data with <CR><LF>.<CR><LF>\r\n";
        }
        if ($this->lastCommand === 'QUIT') {
            return "221 Bye\r\n";
        }

        return "250 OK\r\n";
    }
}
