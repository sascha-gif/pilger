<?php
declare(strict_types=1);

/**
 * Eine Mail verschicken — mehr nicht.
 *
 * Warum von Hand und nicht mit einer Bibliothek: dieses Projekt hat keinen
 * Composer, und das soll so bleiben. Warum nicht `mail()`: im Container gibt
 * es kein Postprogramm, `mail()` faellt dort still ins Leere. Bleibt, SMTP
 * selbst zu sprechen — das sind dreissig Zeilen Protokoll und ein paar
 * Fallstricke, die unten stehen.
 *
 * Geschickt wird ueber das Postfach, das in den Einstellungen steht: Saschas
 * eigener Anbieter, kein neuer Dienst, kein zusaetzliches Konto. Eine Mail
 * vom eigenen Absender an die eigene Adresse landet auch zuverlaessig im
 * Postfach statt im Spam.
 */
final class Mailer
{
    /** Ein haengender Server darf den Morgen nicht blockieren. */
    private const WARTE = 20;

    /** @var resource|null */
    private $leitung = null;

    /**
     * @param ?bool $direktTls Spricht der Server von der ersten Zeile an TLS?
     *                         `null` heisst: an der Portnummer ablesen — 465
     *                         ja, alles andere STARTTLS. Das stimmt bei jedem
     *                         ueblichen Anbieter. Ausdruecklich setzen muss es
     *                         nur, wer auf einem krummen Port sitzt.
     */
    public function __construct(
        private string $host,
        private int $port,
        private string $benutzer,
        private string $passwort,
        private ?bool $direktTls = null,
    ) {
    }

    /**
     * @param  string $text  Nur-Text-Fassung (fuer Programme ohne HTML)
     * @param  string $html  HTML-Fassung
     * @throws RuntimeException wenn der Server nicht mitspielt
     */
    public function schicke(string $von, string $an, string $betreff, string $text, string $html): void
    {
        /* Port 465 spricht von der ersten Zeile an TLS, 587 faengt im Klartext
           an und steigt mit STARTTLS um. Beides kommt vor, also beides hier. */
        $direktTls = $this->direktTls ?? ($this->port === 465);
        $ziel      = ($direktTls ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;

        $fehlerNr   = 0;
        $fehlerText = '';
        $leitung = @stream_socket_client($ziel, $fehlerNr, $fehlerText, self::WARTE);
        if ($leitung === false) {
            throw new RuntimeException(sprintf('%s nicht erreichbar: %s', $ziel, $fehlerText ?: 'kein Grund genannt'));
        }
        $this->leitung = $leitung;
        stream_set_timeout($leitung, self::WARTE);

        try {
            $this->lies(220);
            $this->sprich('EHLO ' . $this->helo(), 250, 'EHLO');

            if (!$direktTls) {
                $this->sprich('STARTTLS', 220, 'STARTTLS');
                if (!@stream_socket_enable_crypto($leitung, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS ist fehlgeschlagen — die Verbindung bliebe im Klartext.');
                }
                /* Nach dem Umstieg faengt die Sitzung von vorn an; das EHLO
                   davor zaehlt nicht mehr. Steht so in RFC 3207. */
                $this->sprich('EHLO ' . $this->helo(), 250, 'EHLO nach STARTTLS');
            }

            $this->sprich('AUTH LOGIN', 334, 'AUTH LOGIN');
            $this->sprich(base64_encode($this->benutzer), 334, 'Benutzername');
            $this->sprich(base64_encode($this->passwort), 235, 'Passwort');

            $this->sprich('MAIL FROM:<' . $this->nurAdresse($von) . '>', 250, 'MAIL FROM');
            $this->sprich('RCPT TO:<' . $this->nurAdresse($an) . '>', 250, 'RCPT TO');
            $this->sprich('DATA', 354, 'DATA');

            $this->schreibe($this->rumpf($von, $an, $betreff, $text, $html) . "\r\n.\r\n");
            $this->lies(250);

            $this->sprich('QUIT', 221, 'QUIT');
        } finally {
            @fclose($leitung);
            $this->leitung = null;
        }
    }

    /**
     * Der Name, mit dem wir uns vorstellen.
     *
     * Manche Server weisen ein EHLO ohne Punkt ab. Im Container heisst der
     * Rechner irgendetwas mit Zufallsziffern, also wird der Absender genommen:
     * die Domain dahinter existiert garantiert.
     */
    private function helo(): string
    {
        $teil = strstr($this->benutzer, '@');
        return $teil === false ? 'localhost.localdomain' : substr($teil, 1);
    }

    /** `Sascha <a@b.de>` → `a@b.de`. Im Protokoll darf nur die Adresse stehen. */
    private function nurAdresse(string $wer): string
    {
        if (preg_match('/<([^>]+)>/', $wer, $t)) {
            return trim($t[1]);
        }
        return trim($wer);
    }

    private function rumpf(string $von, string $an, string $betreff, string $text, string $html): string
    {
        $grenze = 'pilger-' . bin2hex(random_bytes(12));

        /* Umlaute im Betreff muessen kodiert werden, sonst stehen sie als
           Fragezeichen im Posteingang. */
        $kopf = [
            'Date: ' . date('r'),
            'From: ' . $this->kopfAdresse($von),
            'To: ' . $this->kopfAdresse($an),
            'Subject: ' . $this->kodiert($betreff),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $this->helo() . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $grenze . '"',
        ];

        /* Beide Fassungen mitschicken: HTML fuers Auge, Text fuer alles, was
           kein HTML anzeigt — und fuer die Vorschau auf dem Sperrbildschirm,
           die oft den Textteil nimmt. */
        $teile = [
            '--' . $grenze,
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            trim(chunk_split(base64_encode($text), 76, "\r\n")),
            '--' . $grenze,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            trim(chunk_split(base64_encode($html), 76, "\r\n")),
            '--' . $grenze . '--',
        ];

        return implode("\r\n", $kopf) . "\r\n\r\n" . implode("\r\n", $teile);
    }

    private function kopfAdresse(string $wer): string
    {
        if (preg_match('/^\s*(.+?)\s*<([^>]+)>\s*$/', $wer, $t)) {
            return $this->kodiert($t[1]) . ' <' . trim($t[2]) . '>';
        }
        return trim($wer);
    }

    /** RFC 2047, damit „Morgenpost für Sascha" auch so ankommt. */
    private function kodiert(string $s): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $s)) {
            return $s;
        }
        return '=?UTF-8?B?' . base64_encode($s) . '?=';
    }

    /**
     * Eine Zeile senden und die Antwort pruefen.
     *
     * `$schritt` ist ein **Name**, nicht die gesendete Zeile. Das ist keine
     * Kosmetik: beim Anmelden gehen Benutzername und Passwort base64-kodiert
     * ueber die Leitung, und stuende die gesendete Zeile in der
     * Fehlermeldung, stuende dort bei jedem abgelehnten Login das Passwort —
     * base64 ist keine Verschluesselung. Die Meldung landet im Protokoll und
     * auf der Seite.
     */
    private function sprich(string $zeile, int $erwartet, string $schritt): string
    {
        $this->schreibe($zeile . "\r\n");
        return $this->lies($erwartet, $schritt);
    }

    private function schreibe(string $was): void
    {
        if (@fwrite($this->leitung, $was) === false) {
            throw new RuntimeException('Die Verbindung zum Mailserver ist abgerissen.');
        }
    }

    /**
     * Antwort lesen und auf den erwarteten Code pruefen.
     *
     * SMTP darf mehrzeilig antworten; dann steht hinter dem Code ein
     * Bindestrich statt eines Leerzeichens, und die letzte Zeile hat das
     * Leerzeichen. Wer nur die erste Zeile liest, verschluckt sich an jedem
     * Server, der seine Faehigkeiten aufzaehlt — also an fast allen.
     */
    /** @param string $wonach Name des Schritts — nie die gesendete Zeile. */
    private function lies(int $erwartet, string $wonach = ''): string
    {
        $alles = '';
        while (true) {
            $zeile = fgets($this->leitung, 1024);
            if ($zeile === false) {
                $info = stream_get_meta_data($this->leitung);
                throw new RuntimeException(!empty($info['timed_out'])
                    ? 'Der Mailserver hat nicht geantwortet.'
                    : 'Die Verbindung zum Mailserver wurde geschlossen.');
            }
            $alles .= $zeile;
            if (strlen($zeile) < 4 || $zeile[3] !== '-') {
                break;
            }
        }

        $code = (int) substr($alles, 0, 3);
        if ($code !== $erwartet) {
            $schritt = $wonach === '' ? '' : ' bei ' . $wonach;
            throw new RuntimeException(sprintf(
                'Mailserver antwortete %d statt %d%s: %s',
                $code,
                $erwartet,
                $schritt,
                trim(substr($alles, 0, 200))
            ));
        }

        return $alles;
    }
}
