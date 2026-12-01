<?php
declare(strict_types=1);

namespace WomanLab\Controllers;

use PDO;
use WomanLab\Support\ApiResponse;
use WomanLab\Support\Auth;

final class OrderHistoryController
{
    public static function list(PDO $db): never
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            ApiResponse::fail('method_not_allowed', 405);
        }
        $user = Auth::requireRole('cliente');

        $query = $db->prepare(
            'SELECT codigo_orden, monto_total, estado, dte_estado, creado_en
             FROM ordenes WHERE usuario_id = ? ORDER BY creado_en DESC LIMIT 50'
        );
        $query->execute([(int) $user['id']]);
        $orders = $query->fetchAll(PDO::FETCH_ASSOC);

        if ($orders !== []) {
            $codes = array_column($orders, 'codigo_orden');
            $placeholders = implode(',', array_fill(0, count($codes), '?'));
            $itemsQuery = $db->prepare(
                "SELECT o.codigo_orden, p.nombre, oi.cantidad, oi.precio_unitario
                 FROM orden_items oi
                 JOIN ordenes o ON o.id = oi.orden_id
                 JOIN productos p ON p.id = oi.producto_id
                 WHERE o.codigo_orden IN ($placeholders)
                 ORDER BY p.nombre"
            );
            $itemsQuery->execute($codes);
            $itemsByOrder = [];
            foreach ($itemsQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $itemsByOrder[(string) $row['codigo_orden']][] = [
                    'nombre' => $row['nombre'],
                    'cantidad' => (int) $row['cantidad'],
                    'precio_unitario' => (int) $row['precio_unitario'],
                ];
            }
            foreach ($orders as &$order) {
                $order['items'] = $itemsByOrder[(string) $order['codigo_orden']] ?? [];
            }
            unset($order);
        }

        ApiResponse::json(['orders' => $orders]);
    }
}
