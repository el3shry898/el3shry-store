<?php
// تصدير كل الطلبات CSV — للأدمن بس
require __DIR__ . '/includes/auth.php';
require_admin();
require_export_allowed();
$rows = db()->query("SELECT * FROM orders ORDER BY id DESC")->fetchAll();
$items = [];
foreach (db()->query("SELECT * FROM order_items")->fetchAll() as $it) {
  $items[(int)$it['order_id']][] = $it['name'] . ' ×' . (int)$it['qty'];
}
$file = 'orders-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM عشان العربي يظهر صح في إكسل
fputcsv($out, ['كود الطلب', 'التاريخ', 'الاسم', 'الموبايل', 'موبايل 2', 'المحافظة', 'العنوان', 'طريقة الدفع', 'المنتجات', 'الشحن', 'الإجمالي', 'مقدم الشحن', 'الباقي', 'الحالة', 'تاريخ الشحن', 'تاريخ التسليم', 'إيصال التحويل', 'المنتجات (تفصيل)', 'ملاحظات', 'تفاصيل زيادة']);
foreach ($rows as $o) {
  fputcsv($out, [
    $o['code'], $o['created_at'], $o['name'], $o['phone'], $o['phone2'] ?? '',
    gov_name($o['governorate']), $o['address'],
    $o['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش عند الاستلام',
    number_format((float)$o['total'] - (float)$o['shipping'], 2, '.', ''),
    number_format((float)$o['shipping'], 2, '.', ''),
    number_format((float)$o['total'], 2, '.', ''),
    number_format((float)($o['deposit'] ?? 0), 2, '.', ''),
    number_format((float)($o['due'] ?? 0), 2, '.', ''),
    status_label($o['status']),
    $o['shipped_at'] ?? '', $o['delivered_at'] ?? '',
    !empty($o['receipt_img']) ? 'نعم' : 'لا',
    implode(' | ', $items[(int)$o['id']] ?? []),
    $o['note'] ?? '', $o['extra'] ?? '',
  ]);
}
fclose($out);
