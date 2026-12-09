<?php
declare(strict_types=1);

namespace WomanLab\Services;

use RuntimeException;

final class Mailer
{
    private const COLOR_BG = '#0c0618';
    private const COLOR_CARD = '#160a2d';
    private const COLOR_CARD_ALT = '#1c0e36';
    private const COLOR_PRIMARY = '#a855f7';
    private const COLOR_PRIMARY_DARK = '#8b5cf6';
    private const COLOR_PRIMARY_DEEP = '#9333ea';
    private const COLOR_SECONDARY = '#d8b4fe';
    private const COLOR_TEXT = '#f3e8ff';
    private const COLOR_MUTED = '#c084fc';
    private const COLOR_BORDER = 'rgba(168, 85, 247, 0.35)';
    private const COLOR_ACCENT_PINK = '#e1306c';
    private const COLOR_ACCENT_GREEN = '#25d366';

    private const WHATSAPP_URL = 'https://wa.me/message/ETH2YQ3YBNFMC1';
    private const INSTAGRAM_URL = 'https://www.instagram.com/womanlab.cl/';
    private const ADDRESS_TEXT = 'Av. Michimalonco 1231, San Pedro de la Paz';

    public function sendVerification(string $email, string $name, string $token, ?string $traceId = null): void
    {
        $traceId ??= bin2hex(random_bytes(8));
        $this->logConfiguration($traceId, 'verification');
        $baseUrl = $this->baseUrl();
        $url = $baseUrl . '/api/auth.php?action=verify&token=' . rawurlencode($token);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        $benefits = $this->benefitsList([
            'Reserva tus clases y membresías en segundos',
            'Sigue el estado de tus compras y pedidos',
            'Recibe promociones exclusivas para socias',
        ]);

        $body = '<p style="margin:0 0 1.25rem;">Hola <strong style="color:' . self::COLOR_TEXT . ';">' . $safeName . '</strong>, gracias por crear tu cuenta en Woman Lab.</p>'
            . '<p style="margin:0 0 1.5rem;">Confirma tu correo para activarla y empezar a disfrutar de todo esto:</p>'
            . $benefits
            . '<div style="margin:1.75rem 0;">' . $this->button('Verificar mi correo', $url) . '</div>'
            . '<p style="margin:0; font-size:0.85rem; color:' . self::COLOR_MUTED . ';">Si el botón no funciona, copia y pega este enlace en tu navegador:<br>'
            . '<a href="' . $safeUrl . '" style="color:' . self::COLOR_PRIMARY . ';">' . $safeUrl . '</a></p>';

        $this->send(
            $email,
            'Verifica tu correo | Woman Lab',
            "Hola {$name}, confirma tu correo para activar tu cuenta: {$url}",
            $this->layout('Confirma tu cuenta', 'Bienvenida a Woman Lab', $body),
            $traceId,
            'verification'
        );
    }

    public function sendPasswordReset(string $email, string $name, string $token, ?string $traceId = null): void
    {
        $traceId ??= bin2hex(random_bytes(8));
        $this->logConfiguration($traceId, 'password_reset');
        $url = $this->baseUrl() . '/#reset_token=' . rawurlencode($token);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body = '<p>Hola ' . $safeName . ', recibimos una solicitud para cambiar tu contraseña.</p>'
            . '<p>El enlace vence en una hora. Si no solicitaste este cambio, ignora este correo.</p>'
            . $this->button('Cambiar contraseña', $url)
            . '<p>También puedes copiar este enlace: <a href="' . $safeUrl . '">' . $safeUrl . '</a></p>';
        $this->send($email, 'Recupera tu contraseña | Woman Lab',
            "Hola {$name}, cambia tu contraseña usando este enlace, válido durante una hora: {$url}",
            $this->layout('Recupera tu contraseña', 'Seguridad de tu cuenta', $body),
            $traceId, 'password_reset');
    }

    /**
     * @param array<int, array{nombre: string, cantidad: int, precio_unitario: int}> $items
     */
    public function sendPurchaseConfirmation(string $email, string $name, string $orderCode, array $items, int $total): void
    {
        $traceId = bin2hex(random_bytes(8));
        $this->logConfiguration($traceId, 'purchase');
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeCode = htmlspecialchars($orderCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $rows = '';
        $textItems = '';
        foreach ($items as $index => $item) {
            $itemName = htmlspecialchars((string) $item['nombre'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $qty = (int) $item['cantidad'];
            $subtotal = $qty * (int) $item['precio_unitario'];
            $rowBg = $index % 2 === 0 ? self::COLOR_CARD_ALT : self::COLOR_CARD;
            $rows .= '<tr style="background:' . $rowBg . ';">'
                . '<td style="padding:0.75rem 1rem; color:' . self::COLOR_TEXT . '; font-size:0.9rem;">' . $qty . ' &times; ' . $itemName . '</td>'
                . '<td style="padding:0.75rem 1rem; color:' . self::COLOR_TEXT . '; font-size:0.9rem; text-align:right; white-space:nowrap;">' . $this->money($subtotal) . '</td>'
                . '</tr>';
            $textItems .= "- {$qty} x {$item['nombre']}: " . $this->money($subtotal) . "\n";
        }

        $body = '<p style="margin:0 0 1.25rem;">Hola <strong style="color:' . self::COLOR_TEXT . ';">' . $safeName . '</strong>, confirmamos que recibimos tu pago. ¡Gracias por entrenar con nosotras!</p>'
            . '<div style="margin:0 0 1.5rem;">'
            . $this->pill('✓ Pago confirmado', self::COLOR_ACCENT_GREEN)
            . '&nbsp;' . $this->pill('Pedido ' . $safeCode, self::COLOR_PRIMARY)
            . '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:0; border-radius:12px; overflow:hidden; border:1px solid ' . self::COLOR_BORDER . ';">'
            . '<tr style="background:' . self::COLOR_PRIMARY_DEEP . ';"><td style="padding:0.65rem 1rem; color:#ffffff; font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em;">Producto</td>'
            . '<td style="padding:0.65rem 1rem; color:#ffffff; font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; text-align:right;">Subtotal</td></tr>'
            . $rows
            . '<tr><td style="padding:0.9rem 1rem; color:' . self::COLOR_TEXT . '; font-weight:700; background:' . self::COLOR_PRIMARY . ';">Total pagado</td>'
            . '<td style="padding:0.9rem 1rem; color:#ffffff; font-weight:800; text-align:right; background:' . self::COLOR_PRIMARY . ';">' . $this->money($total) . '</td></tr>'
            . '</table>'
            . '<p style="margin:1.5rem 0 0; color:' . self::COLOR_MUTED . '; font-size:0.85rem;">Conserva este correo como comprobante de tu compra. Si tienes dudas, escríbenos por WhatsApp y te ayudamos.</p>';

        $text = "Hola {$name}, confirmamos tu pago.\nPedido: {$orderCode}\n\n{$textItems}\nTotal: " . $this->money($total);

        $this->send(
            $email,
            'Confirmación de compra ' . $orderCode . ' | Woman Lab',
            $text,
            $this->layout('¡Tu pago fue aprobado!', 'Compra confirmada', $body),
            $traceId,
            'purchase'
        );
    }

    private function send(string $email, string $subject, string $text, string $html, string $traceId, string $purpose): void
    {
        $from = $_ENV['MAIL_FROM'] ?? '';
        if (!is_string($from) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        $boundary = 'womanlab_' . bin2hex(random_bytes(16));
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text), 76, "\r\n")
            . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html), 76, "\r\n")
            . "--{$boundary}--";
        $headers = "From: {$from}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"{$boundary}\"";
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $transport = $_ENV['MAIL_TRANSPORT'] ?? 'mail';
        if ($transport === 'smtp') {
            $this->sendSmtp($email, $from, $encodedSubject, $headers, $body, $traceId, $purpose);
            return;
        }
        if ($transport !== 'mail') {
            error_log("[mail trace={$traceId} type={$purpose}] event=configuration_invalid field=transport");
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        error_log("[mail trace={$traceId} type={$purpose}] transport=php_mail event=send_attempt");
        if (!mail($email, $encodedSubject, $body, $headers)) {
            error_log("[mail trace={$traceId} type={$purpose}] event=transport_rejected");
            throw new RuntimeException('No fue posible enviar el correo.');
        }
        error_log("[mail trace={$traceId} type={$purpose}] event=transport_accepted delivery=unconfirmed");
    }

    private function sendSmtp(string $email, string $from, string $subject, string $headers, string $body, string $traceId, string $purpose): void
    {
        $host = $_ENV['MAIL_SMTP_HOST'] ?? '';
        $port = $_ENV['MAIL_SMTP_PORT'] ?? '';
        $username = $_ENV['MAIL_SMTP_USERNAME'] ?? '';
        $password = $_ENV['MAIL_SMTP_PASSWORD'] ?? '';
        if (!is_string($host) || strlen($host) > 253 || !preg_match('/^(?=.{1,253}$)[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$/D', $host)
            || !is_string($port) || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535
            || !is_string($username) || $username === '' || !is_string($password) || $password === ''
            || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log("[mail trace={$traceId} type={$purpose}] transport=smtp event=configuration_invalid");
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        $curl = curl_init('smtps://' . $host . ':' . $port);
        if ($curl === false) {
            error_log("[mail trace={$traceId} type={$purpose}] transport=smtp event=initialization_failed");
            throw new RuntimeException('No fue posible iniciar el envío de correo.');
        }
        $message = "To: {$email}\r\nSubject: {$subject}\r\n{$headers}\r\n\r\n{$body}\r\n";
        $offset = 0;
        try {
            $options = [
                CURLOPT_USERNAME => $username,
                CURLOPT_PASSWORD => $password,
                CURLOPT_MAIL_FROM => '<' . $from . '>',
                CURLOPT_MAIL_RCPT => ['<' . $email . '>'],
                CURLOPT_UPLOAD => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_READFUNCTION => static function ($handle, $stream, int $length) use ($message, &$offset): string {
                    $chunk = substr($message, $offset, $length);
                    $offset += strlen($chunk);
                    return $chunk;
                },
            ];
            if (!curl_setopt_array($curl, $options)) {
                error_log("[mail trace={$traceId} type={$purpose}] transport=smtp event=initialization_failed");
                throw new RuntimeException('No fue posible iniciar el envío de correo.');
            }
            error_log("[mail trace={$traceId} type={$purpose}] transport=smtp event=send_attempt");
            $result = curl_exec($curl);
            $error = curl_errno($curl);
            $responseCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($result === false) {
                error_log("[mail trace={$traceId} type={$purpose}] transport=smtp event=transport_rejected curl_code={$error} smtp_code={$responseCode}");
                throw new RuntimeException('No fue posible enviar el correo.');
            }
            error_log("[mail trace={$traceId} type={$purpose}] transport=smtp event=transport_accepted smtp_code={$responseCode} delivery=unconfirmed");
        } finally {
            curl_close($curl);
        }
    }

    private function layout(string $heading, string $eyebrow, string $bodyHtml): string
    {
        $baseUrl = $this->baseUrl();
        $logoUrl = $baseUrl . '/assets/images/woman_lab_logo.png';
        $safeHeading = htmlspecialchars($heading, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeEyebrow = htmlspecialchars(mb_strtoupper($eyebrow), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"></head>'
            . '<body style="margin:0; padding:0; background:' . self::COLOR_BG . '; font-family:\'Helvetica Neue\', Arial, sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="' . self::COLOR_BG . '" style="background:' . self::COLOR_BG . '; padding:2.5rem 1rem;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px; background:' . self::COLOR_CARD . '; border-radius:22px; overflow:hidden; border:1px solid ' . self::COLOR_BORDER . '; box-shadow:0 20px 45px -15px rgba(0,0,0,0.85);">'
            . '<tr><td align="center" bgcolor="' . self::COLOR_PRIMARY_DEEP . '" style="background:linear-gradient(135deg, ' . self::COLOR_PRIMARY_DEEP . ', ' . self::COLOR_PRIMARY_DARK . ', ' . self::COLOR_PRIMARY . '); padding:2.5rem 1.5rem 2rem;">'
            . '<img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="Woman Lab" height="64" style="height:64px; display:block; margin:0 auto 1rem;">'
            . '<div style="color:' . self::COLOR_SECONDARY . '; font-size:0.72rem; font-weight:700; letter-spacing:0.12em; margin-bottom:0.5rem;">' . $safeEyebrow . '</div>'
            . '<div style="color:#ffffff; font-size:1.45rem; font-weight:800; letter-spacing:0.01em;">' . $safeHeading . '</div>'
            . '</td></tr>'
            . '<tr><td height="4" bgcolor="' . self::COLOR_ACCENT_PINK . '" style="background:' . self::COLOR_ACCENT_PINK . '; line-height:4px; font-size:0;">&nbsp;</td></tr>'
            . '<tr><td style="padding:2.25rem 1.75rem; color:' . self::COLOR_TEXT . '; font-size:0.95rem; line-height:1.65;">' . $bodyHtml . '</td></tr>'
            . '<tr><td style="padding:0 1.75rem;"><div style="border-top:1px solid ' . self::COLOR_BORDER . ';"></div></td></tr>'
            . '<tr><td align="center" style="padding:1.5rem 1.75rem;">'
            . '<a href="' . self::WHATSAPP_URL . '" style="color:' . self::COLOR_ACCENT_GREEN . '; font-size:0.82rem; font-weight:700; text-decoration:none;">WhatsApp</a>'
            . '<span style="color:' . self::COLOR_BORDER . '; padding:0 0.5rem;">&middot;</span>'
            . '<a href="' . self::INSTAGRAM_URL . '" style="color:' . self::COLOR_ACCENT_PINK . '; font-size:0.82rem; font-weight:700; text-decoration:none;">Instagram @womanlab.cl</a>'
            . '</td></tr>'
            . '<tr><td align="center" style="padding:0 1.75rem 1.75rem; color:' . self::COLOR_MUTED . '; font-size:0.78rem;">'
            . 'Woman Lab · Entrenamiento femenino, membresías &amp; servicios<br>' . self::ADDRESS_TEXT
            . '</td></tr>'
            . '</table>'
            . '</td></tr>'
            . '</table>'
            . '</body></html>';
    }

    private function button(string $label, string $url): string
    {
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        return '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td align="center" style="border-radius:999px; background:linear-gradient(135deg, '
            . self::COLOR_PRIMARY_DARK . ', ' . self::COLOR_PRIMARY . '); box-shadow:0 10px 25px -8px ' . self::COLOR_PRIMARY . ';">'
            . '<a href="' . $safeUrl . '" style="display:inline-block; padding:0.9rem 2rem; color:#ffffff; font-weight:700; text-decoration:none; font-size:0.95rem;">' . $safeLabel . '</a>'
            . '</td></tr></table>';
    }

    private function pill(string $label, string $color): string
    {
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<span style="display:inline-block; padding:0.3rem 0.85rem; border-radius:999px; background:' . $color . '; color:#ffffff; font-size:0.75rem; font-weight:700;">' . $safeLabel . '</span>';
    }

    /**
     * @param array<int, string> $items
     */
    private function benefitsList(array $items): string
    {
        $rows = '';
        foreach ($items as $item) {
            $safeItem = htmlspecialchars($item, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $rows .= '<tr>'
                . '<td style="padding:0.3rem 0.6rem 0.3rem 0; color:' . self::COLOR_ACCENT_PINK . '; font-weight:800; vertical-align:top; width:1.4rem;">&#10003;</td>'
                . '<td style="padding:0.3rem 0; color:' . self::COLOR_TEXT . '; font-size:0.9rem;">' . $safeItem . '</td>'
                . '</tr>';
        }

        return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin-bottom:0.25rem;">' . $rows . '</table>';
    }

    private function money(int $amount): string
    {
        return '$' . number_format($amount, 0, ',', '.');
    }

    private function baseUrl(): string
    {
        $baseUrl = rtrim($_ENV['APP_URL'] ?? '', '/');
        [$urlStatus, $fromStatus] = $this->configurationStatus();
        if ($urlStatus !== 'valid' || $fromStatus !== 'valid') {
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        return $baseUrl;
    }

    private function logConfiguration(string $traceId, string $purpose): void
    {
        [$urlStatus, $fromStatus] = $this->configurationStatus();
        $transport = $_ENV['MAIL_TRANSPORT'] ?? 'mail';
        $safeTransport = in_array($transport, ['mail', 'smtp'], true) ? $transport : 'invalid';
        $sendmailConfigured = (string) ini_get('sendmail_path') !== '' ? 'yes' : 'no';
        error_log("[mail trace={$traceId} type={$purpose}] event=configuration app_url={$urlStatus} mail_from={$fromStatus} transport={$safeTransport} sendmail_path_configured={$sendmailConfigured} sapi=" . PHP_SAPI);
        if ($safeTransport === 'smtp') {
            $fields = [];
            foreach (['HOST', 'PORT', 'USERNAME', 'PASSWORD'] as $field) {
                $fields[] = strtolower($field) . '=' . (empty($_ENV['MAIL_SMTP_' . $field]) ? 'missing' : 'configured');
            }
            error_log("[mail trace={$traceId} type={$purpose}] event=smtp_configuration " . implode(' ', $fields));
        }
    }

    private function configurationStatus(): array
    {
        $baseUrl = rtrim($_ENV['APP_URL'] ?? '', '/');
        $parts = parse_url($baseUrl);
        $validUrl = is_array($parts) && in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            && !empty($parts['host']) && !isset($parts['query']) && !isset($parts['fragment']);
        $from = $_ENV['MAIL_FROM'] ?? '';
        return [
            $baseUrl === '' ? 'missing' : ($validUrl ? 'valid' : 'invalid'),
            $from === '' ? 'missing' : (filter_var($from, FILTER_VALIDATE_EMAIL) ? 'valid' : 'invalid'),
        ];
    }
}