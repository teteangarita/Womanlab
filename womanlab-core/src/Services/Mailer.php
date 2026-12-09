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

    public function sendVerification(string $email, string $name, string $token): void
    {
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
            $this->layout('Confirma tu cuenta', 'Bienvenida a Woman Lab', $body)
        );
    }

    /**
     * @param array<int, array{nombre: string, cantidad: int, precio_unitario: int}> $items
     */
    public function sendPurchaseConfirmation(string $email, string $name, string $orderCode, array $items, int $total): void
    {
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
            $this->layout('¡Tu pago fue aprobado!', 'Compra confirmada', $body)
        );
    }

    public function sendPasswordReset(string $email, string $name, string $token): void
    {
        $baseUrl = $this->baseUrl();
        $url = $baseUrl . '/reset_password.php?token=' . rawurlencode($token);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        $body = '<p style="margin:0 0 1.25rem;">Hola <strong style="color:' . self::COLOR_TEXT . ';">' . $safeName . '</strong>, recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>'
            . '<p style="margin:0 0 1.5rem;">Usa el siguiente enlace dentro de la próxima hora:</p>'
            . '<div style="margin:1.75rem 0;">' . $this->button('Restablecer contraseña', $url) . '</div>'
            . '<p style="margin:0 0 1rem; font-size:0.85rem; color:' . self::COLOR_MUTED . ';">Si no solicitaste este cambio, puedes ignorar este correo. El enlace caduca en una hora.</p>'
            . '<p style="margin:0; font-size:0.85rem; color:' . self::COLOR_MUTED . ';">Si el botón no funciona, copia y pega este enlace en tu navegador:<br>'
            . '<a href="' . $safeUrl . '" style="color:' . self::COLOR_PRIMARY . ';">' . $safeUrl . '</a></p>';

        $this->send(
            $email,
            'Restablece tu contraseña | Woman Lab',
            "Hola {$name}, restablece tu contraseña desde este enlace válido por una hora: {$url}",
            $this->layout('Restablecer contraseña', 'Recuperación de cuenta', $body)
        );
    }

    private function send(string $email, string $subject, string $text, string $html): void
    {
        $from = $_ENV['MAIL_FROM'] ?? '';
        if ($from === '') {
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        $boundary = 'womanlab_' . bin2hex(random_bytes(16));
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$text}\r\n"
            . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$html}\r\n"
            . "--{$boundary}--";
        $headers = "From: {$from}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"{$boundary}\"";

        if (!mail($email, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers)) {
            throw new RuntimeException('No fue posible enviar el correo.');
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
        if ($baseUrl === '' || ($_ENV['MAIL_FROM'] ?? '') === '') {
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        return $baseUrl;
    }
}