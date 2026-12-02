<?php
declare(strict_types=1);

namespace WomanLab\Services;

use RuntimeException;

final class Mailer
{
    public function sendVerification(string $email, string $name, string $token): void
    {
        $baseUrl = rtrim($_ENV['APP_URL'] ?? '', '/');
        $from = $_ENV['MAIL_FROM'] ?? '';
        if ($baseUrl === '' || $from === '') {
            throw new RuntimeException('El envío de correo no está configurado.');
        }

        $url = $baseUrl . '/api/auth.php?action=verify&token=' . rawurlencode($token);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $subject = 'Verifica tu correo | Woman Lab';
        $text = "Hola {$name}, confirma tu correo para activar tu cuenta: {$url}";
        $html = '<!doctype html><html lang="es"><meta charset="utf-8"><p>Hola ' . $safeName
            . ', confirma tu correo para activar tu cuenta.</p><p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8')
            . '">Verificar correo</a></p></html>';
        $boundary = 'womanlab_' . bin2hex(random_bytes(16));
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$text}\r\n"
            . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$html}\r\n"
            . "--{$boundary}--";
        $headers = "From: {$from}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"{$boundary}\"";

        if (!mail($email, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers)) {
            throw new RuntimeException('No fue posible enviar el correo de verificación.');
        }
    }

    public function sendPaymentReceipt(array $order, array $items): void
    {
        $email = (string) ($order['cliente_email'] ?? '');
        $from = (string) ($_ENV['MAIL_FROM'] ?? '');
        $orderCode = (string) ($order['codigo_orden'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $from === '' || preg_match('/[\r\n]/', $from)
            || $orderCode === '' || $items === []) {
            throw new RuntimeException('Los datos para enviar el comprobante de pago no son válidos.');
        }

        $name = (string) ($order['cliente_nombre'] ?? '');
        $paymentId = (string) ($order['mp_payment_id'] ?? '');
        $total = (int) ($order['monto_total'] ?? 0);
        $orderState = (string) ($order['estado'] ?? '');
        $statusText = $orderState === 'paid_out_of_stock'
            ? 'Pago recibido. El pedido requiere revisión de disponibilidad; Woman Lab te contactará.'
            : 'Pago confirmado.';
        $currencyTotal = '$' . number_format($total, 0, ',', '.') . ' CLP';
        $lines = [];
        $rows = '';
        foreach ($items as $item) {
            $itemName = (string) ($item['nombre'] ?? '');
            $quantity = (int) ($item['cantidad'] ?? 0);
            $unitPrice = (int) ($item['precio_unitario'] ?? 0);
            $lineTotal = $quantity * $unitPrice;
            $lines[] = sprintf(
                '%d x %s - $%s CLP',
                $quantity,
                $itemName,
                number_format($lineTotal, 0, ',', '.')
            );
            $rows .= '<tr><td style="padding:8px;border-bottom:1px solid #ddd;">'
                . htmlspecialchars($itemName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</td><td style="padding:8px;border-bottom:1px solid #ddd;text-align:center;">'
                . $quantity . '</td><td style="padding:8px;border-bottom:1px solid #ddd;text-align:right;">$'
                . number_format($lineTotal, 0, ',', '.') . ' CLP</td></tr>';
        }

        $subject = 'Pago confirmado ' . $orderCode . ' | Woman Lab';
        $text = "Hola {$name},\n\n{$statusText}\n\nPedido: {$orderCode}\n"
            . "Transacción Mercado Pago: {$paymentId}\nDetalle:\n- " . implode("\n- ", $lines)
            . "\nTotal: {$currencyTotal}\nEntrega: Retiro en sucursal.\n";
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeOrderCode = htmlspecialchars($orderCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safePaymentId = htmlspecialchars($paymentId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="es"><meta charset="utf-8"><p>Hola ' . $safeName
            . ',</p><p>' . htmlspecialchars($statusText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p><p><strong>Pedido:</strong> ' . $safeOrderCode . '<br><strong>Transacción Mercado Pago:</strong> '
            . $safePaymentId . '</p><table style="border-collapse:collapse;width:100%;"><thead><tr>'
            . '<th style="padding:8px;text-align:left;">Artículo</th><th style="padding:8px;">Cantidad</th>'
            . '<th style="padding:8px;text-align:right;">Total</th></tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p><strong>Total pagado:</strong> ' . $currencyTotal . '</p>'
            . '<p><strong>Entrega:</strong> Retiro en sucursal.</p></html>';

        $boundary = 'womanlab_' . bin2hex(random_bytes(16));
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$text}\r\n"
            . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$html}\r\n"
            . "--{$boundary}--";
        $headers = "From: {$from}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"{$boundary}\"";

        if (!mail($email, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers)) {
            throw new RuntimeException('No fue posible enviar el comprobante de pago.');
        }
    }
}