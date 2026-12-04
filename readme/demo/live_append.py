import json, os, random, sys, time
from datetime import datetime, timedelta, timezone
root, trigger = sys.argv[1], sys.argv[2]
while not os.path.exists(trigger):
    time.sleep(0.2)
tz = timezone(timedelta(hours=1))
EVENTS = [
    ('prod.log', 'request', 'INFO', 'Matched route "app_checkout".', {'route': 'app_checkout', 'method': 'POST'}),
    ('payment.log', 'payment', 'WARNING', 'Payment gateway responded slowly', {'gateway': 'stripe', 'duration_ms': 4821, 'order': 'ORD-21874'}),
    ('prod.log', 'app', 'INFO', 'Order ORD-21875 placed', {'order': 'ORD-21875', 'total': 184.9, 'currency': 'EUR', 'items': 3}),
    ('messenger.log', 'messenger', 'ERROR', 'Error thrown while handling message App\\Message\\SyncInventory. Sending for retry #2 using 2000 ms delay.', {'retry': 2, 'error': 'Connection to warehouse API timed out after 10 seconds'}),
    ('security.log', 'security', 'WARNING', 'Authentication failed for user "admin@example.com"', {'user': 'admin@example.com', 'ip': '45.148.10.77', 'reason': 'Invalid credentials.'}),
    ('prod.log', 'request', 'CRITICAL', 'Uncaught PHP Exception Error: "Call to a member function getPrice() on null" at CheckoutController.php line 87', {'exception': '[object] (Error(code: 0): Call to a member function getPrice() on null at /var/www/shop/src/Controller/CheckoutController.php:87)'}),
    ('prod.log', 'app', 'NOTICE', 'Product SKU-TR-118 stock is low', {'sku': 'SKU-TR-118', 'stock': 2, 'warehouse': 'PRG-1'}),
    ('payment.log', 'payment', 'ERROR', 'Payment for order ORD-21876 was declined', {'order': 'ORD-21876', 'gateway': 'stripe', 'code': 'insufficient_funds'}),
    ('dev.log', 'cache', 'DEBUG', 'Cache miss for key "catalog.category.12"', {'key': 'catalog.category.12', 'pool': 'cache.app'}),
    ('prod.log', 'app', 'INFO', 'Order ORD-21877 placed', {'order': 'ORD-21877', 'total': 62.5, 'currency': 'EUR', 'items': 1}),
]
for file, ch, lvl, msg, ctx in EVENTS[2:8]:
    t = datetime.now(tz).isoformat(timespec='microseconds')
    with open(os.path.join(root, file), 'a') as f:
        f.write('[%s] %s.%s: %s %s []\n' % (t, ch, lvl, msg, json.dumps(ctx, separators=(',', ':'))))
    time.sleep(0.6)
