<?php
declare(strict_types=1);

namespace WomanLab\Services;

use RuntimeException;

final class Mailer
{
    private const COLOR_BG = '#0c0618';
    private const COLOR_CARD = '#160a2d';
    private const COLOR_PRIMARY = '#a855f7';
    private const COLOR_PRIMARY_DARK = '#8b5cf6';
    private const COLOR_TEXT = '#f3e8ff';
    private const COLOR_MUTED = '#c084fc';
    private const COLOR_BORDER = 'rgba(168, 85, 247, 0.35)';

    public function sendVerification(string $email, string $name, string $token): void
    {
        $baseUrl = $this->baseUrl();
        $url = $baseUrl . '/api/auth.php?action=verify&token=' . rawurlencode($token);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $body = '<p style="margin:0 0 1.25rem;">Hola ' . $safeName . ', gracias por crear tu cuenta en Woman Lab.</p>'
            . '<p style="margin:0 0 1.75rem;">Confirma tu correo para activarla y empezar a reservar tus membresías y servicios.</p>'
            . $this->button('Verificar mi correo', $url)
            . '<p style="margin:1.75rem 0 0; font-size:0.85rem; color:' . self::COLOR_MUTED . ';">Si el botón no funciona, copia y pega este enlace en tu navegador:<br>'
            . '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="color:' . self::COLOR_PRIMARY . ';">' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</a></p>';

        $this->send(
            $email,
            'Verifica tu correo | Woman Lab',
            "Hola {$name}, confirma tu correo para activar tu cuenta: {$url}",
            $this->layout('Confirma tu cuenta', $body)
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
        foreach ($items as $item) {
            $itemName = htmlspecialchars((string) $item['nombre'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $qty = (int) $item['cantidad'];
            $subtotal = $qty * (int) $item['precio_unitario'];
            $rows .= '<tr>'
                . '<td style="padding:0.6rem 0; border-bottom:1px solid ' . self::COLOR_BORDER . '; color:' . self::COLOR_TEXT . ';">' . $qty . ' x ' . $itemName . '</td>'
                . '<td style="padding:0.6rem 0; border-bottom:1px solid ' . self::COLOR_BORDER . '; color:' . self::COLOR_TEXT . '; text-align:right;">' . $this->money($subtotal) . '</td>'
                . '</tr>';
            $textItems .= "- {$qty} x {$item['nombre']}: " . $this->money($subtotal) . "\n";
        }

        $body = '<p style="margin:0 0 1.25rem;">Hola ' . $safeName . ', confirmamos que recibimos tu pago. ¡Gracias por entrenar con nosotras!</p>'
            . '<p style="margin:0 0 1.5rem; color:' . self::COLOR_MUTED . ';">Número de pedido: <strong style="color:' . self::COLOR_TEXT . ';">' . $safeCode . '</strong></p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:1.5rem;">' . $rows
            . '<tr><td style="padding:0.85rem 0 0; color:' . self::COLOR_TEXT . '; font-weight:700;">Total pagado</td>'
            . '<td style="padding:0.85rem 0 0; color:' . self::COLOR_PRIMARY . '; font-weight:700; text-align:right;">' . $this->money($total) . '</td></tr>'
            . '</table>'
            . '<p style="margin:0; color:' . self::COLOR_MUTED . '; font-size:0.9rem;">Conserva este correo como comprobante de tu compra. Si tienes dudas, responde este correo y te ayudamos.</p>';

        $text = "Hola {$name}, confirmamos tu pago.\nPedido: {$orderCode}\n\n{$textItems}\nTotal: " . $this->money($total);

        $this->send(
            $email,
            'Confirmación de compra ' . $orderCode . ' | Woman Lab',
            $text,
            $this->layout('¡Tu pago fue aprobado!', $body)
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

    private function layout(string $heading, string $bodyHtml): string
    {
        $baseUrl = $this->baseUrl();
        $logoUrl = $baseUrl . '/assets/images/woman_lab_logo.png';
        $safeHeading = htmlspecialchars($heading, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"></head>'
            . '<body style="margin:0; padding:0; background:' . self::COLOR_BG . '; font-family:Arial, Helvetica, sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::COLOR_BG . '; padding:2rem 1rem;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px; background:' . self::COLOR_CARD . '; border-radius:18px; overflow:hidden; border:1px solid ' . self::COLOR_BORDER . ';">'
            . '<tr><td align="center" style="background:linear-gradient(135deg, ' . self::COLOR_PRIMARY_DARK . ', ' . self::COLOR_PRIMARY . '); padding:2rem 1.5rem;">'
            . '<img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="Woman Lab" height="48" style="height:48px; margin-bottom:0.75rem;">'
            . '<div style="color:#ffffff; font-size:1.3rem; font-weight:700; letter-spacing:0.02em;">' . $safeHeading . '</div>'
            . '</td></tr>'
            . '<tr><td style="padding:2rem 1.75rem; color:' . self::COLOR_TEXT . '; font-size:0.95rem; line-height:1.6;">' . $bodyHtml . '</td></tr>'
            . '<tr><td align="center" style="padding:1.25rem 1.75rem 1.75rem; color:' . self::COLOR_MUTED . '; font-size:0.78rem; border-top:1px solid ' . self::COLOR_BORDER . ';">'
            . 'Woman Lab · Entrenamiento femenino, membresías &amp; servicios'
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
            . self::COLOR_PRIMARY_DARK . ', ' . self::COLOR_PRIMARY . ');">'
            . '<a href="' . $safeUrl . '" style="display:inline-block; padding:0.85rem 1.75rem; color:#ffffff; font-weight:700; text-decoration:none; font-size:0.95rem;">' . $safeLabel . '</a>'
            . '</td></tr></table>';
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