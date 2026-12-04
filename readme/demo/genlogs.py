#!/usr/bin/env python3
"""Generate realistic fake logs for README screenshots (fictional "shop" app)."""
import json
import os
import random
import sys
from datetime import datetime, timedelta, timezone

random.seed(42)
ROOT = sys.argv[1]
NOW = datetime.now(timezone(timedelta(hours=1))).replace(microsecond=0)
DAYS = 14


def path(*p):
    full = os.path.join(ROOT, *p)
    os.makedirs(os.path.dirname(full), exist_ok=True)
    return full


def timeline(n, days=DAYS, spikes=()):
    """n timestamps over `days`, busier in daytime, with optional spike days."""
    out = []
    start = NOW - timedelta(days=days)
    weights = []
    for d in range(days):
        w = 1.0 + 0.35 * random.random()
        if d in spikes:
            w *= 2.6
        if (start + timedelta(days=d)).weekday() >= 5:
            w *= 0.6
        weights.append(w)
    total = sum(weights)
    for d, w in enumerate(weights):
        k = int(n * w / total)
        for _ in range(k):
            hour = int(random.triangular(0, 24, 14)) % 24
            t = start + timedelta(days=d, hours=hour, minutes=random.randint(0, 59), seconds=random.randint(0, 59),
                                  microseconds=random.randint(0, 999999))
            if t < NOW - timedelta(minutes=2):
                out.append(t)
    out.sort()
    return out


def mono_ts(t):
    return t.isoformat(timespec='microseconds')


USERS = ['anna.novak@example.com', 'j.smith@example.com', 'm.kowalski@example.com', 'l.dubois@example.com',
         'p.horvat@example.com', 'admin@example.com']
IPS = ['10.0.4.12', '10.0.4.27', '172.18.0.5', '85.160.21.4', '91.204.13.77', '178.62.10.9', '46.101.88.3']
ROUTES = ['/', '/catalog', '/catalog/shoes', '/catalog/jackets', '/product/trail-runner-2', '/product/rain-shell-pro',
          '/cart', '/checkout', '/checkout/payment', '/account/orders', '/api/products', '/api/cart/items',
          '/api/orders', '/search?q=jacket', '/login', '/wishlist']


def order_id():
    return 'ORD-%d' % random.randint(20400, 21900)


def sku():
    return 'SKU-%s-%03d' % (random.choice(['TR', 'RS', 'BK', 'HD', 'GL']), random.randint(1, 240))


MONOLOG = [
    # (weight, channel, level, message, context factory)
    (30, 'request', 'INFO', 'Matched route "{route}".', lambda: {'route': random.choice(['app_catalog', 'app_product_show', 'app_cart', 'app_checkout', 'api_products_list', 'api_cart_add']), 'method': random.choice(['GET', 'GET', 'POST'])}),
    (14, 'app', 'INFO', 'Order {order} placed', lambda: {'order': order_id(), 'total': round(random.uniform(19, 420), 2), 'currency': 'EUR', 'items': random.randint(1, 6)}),
    (10, 'security', 'INFO', 'User "{user}" authenticated successfully.', lambda: {'user': random.choice(USERS), 'firewall': 'main'}),
    (12, 'app', 'DEBUG', 'Cart recalculated', lambda: {'cart_id': random.randint(9000, 9999), 'items': random.randint(1, 8), 'subtotal': round(random.uniform(10, 300), 2)}),
    (9, 'cache', 'DEBUG', 'Cache miss for key "{key}"', lambda: {'key': 'catalog.category.%d' % random.randint(1, 40), 'pool': 'cache.app'}),
    (8, 'messenger', 'INFO', 'Message App\\Message\\SendOrderConfirmation handled by App\\MessageHandler\\SendOrderConfirmationHandler', lambda: {'order': order_id(), 'transport': 'async'}),
    (6, 'app', 'NOTICE', 'Product {sku} stock is low', lambda: {'sku': sku(), 'stock': random.randint(0, 4), 'warehouse': random.choice(['PRG-1', 'BRN-2'])}),
    (5, 'payment', 'WARNING', 'Payment gateway responded slowly', lambda: {'gateway': 'stripe', 'duration_ms': random.randint(2100, 6800), 'order': order_id()}),
    (4, 'security', 'WARNING', 'Authentication failed for user "{user}"', lambda: {'user': random.choice(USERS), 'ip': random.choice(IPS), 'reason': 'Invalid credentials.'}),
    (3, 'app', 'WARNING', 'Coupon "{coupon}" is expired', lambda: {'coupon': random.choice(['BLACKFRIDAY', 'WELCOME10', 'SPRING24']), 'user': random.choice(USERS)}),
    (3, 'php', 'WARNING', 'Warning: Undefined array key "variant" in /var/www/shop/src/Service/PriceCalculator.php line 118', lambda: {'exception': '[object] (ErrorException(code: 0): Warning: Undefined array key "variant" at /var/www/shop/src/Service/PriceCalculator.php:118)'}),
    (3, 'request', 'ERROR', 'Uncaught PHP Exception Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException: "No route found for "GET {route}"" at RouterListener.php line 156', lambda: {'route': random.choice(['/wp-login.php', '/.env', '/product/old-model-1', '/catalog/sale-2023'])}),
    (3, 'payment', 'ERROR', 'Payment for order {order} was declined', lambda: {'order': order_id(), 'gateway': 'stripe', 'code': random.choice(['card_declined', 'insufficient_funds', 'expired_card'])}),
    (2, 'messenger', 'ERROR', 'Error thrown while handling message App\\Message\\SyncInventory. Sending for retry #{retry} using 2000 ms delay.', lambda: {'retry': random.randint(1, 3), 'error': 'Connection to warehouse API timed out after 10 seconds'}),
    (2, 'app', 'ERROR', 'Invoice PDF generation failed for order {order}', lambda: {'order': order_id(), 'exception': '[object] (RuntimeException(code: 0): wkhtmltopdf exited with code 1 at /var/www/shop/src/Invoice/PdfRenderer.php:64)'}),
    (1, 'request', 'CRITICAL', 'Uncaught PHP Exception Doctrine\\DBAL\\Exception\\ConnectionException: "An exception occurred in the driver: SQLSTATE[HY000] [2002] Connection refused" at ExceptionConverter.php line 101', lambda: {'exception': '[object] (Doctrine\\DBAL\\Exception\\ConnectionException(code: 2002): An exception occurred in the driver: SQLSTATE[HY000] [2002] Connection refused at /var/www/shop/vendor/doctrine/dbal/src/Driver/API/MySQL/ExceptionConverter.php:101)'}),
    (1, 'request', 'CRITICAL', 'Uncaught PHP Exception Error: "Call to a member function getPrice() on null" at CheckoutController.php line 87', lambda: {'exception': '[object] (Error(code: 0): Call to a member function getPrice() on null at /var/www/shop/src/Controller/CheckoutController.php:87)'}),
    (0.4, 'app', 'ALERT', 'Disk usage on /var/www/shop/var is above 90%', lambda: {'usage': '%d%%' % random.randint(91, 97), 'host': 'web-01'}),
    (0.2, 'app', 'EMERGENCY', 'Database is unreachable, checkout disabled', lambda: {'host': 'db-primary', 'attempts': 5}),
]


def gen_monolog(file, n, pool, spikes=(), level_boost=None):
    weights = [w * (level_boost.get(lvl, 1) if level_boost else 1) for (w, _, lvl, _, _) in pool]
    with open(path(file), 'w') as f:
        for t in timeline(n, spikes=spikes):
            w, ch, lvl, msg, ctx = random.choices(pool, weights)[0]
            c = ctx()
            text = msg.format(**{k: v for k, v in c.items() if isinstance(v, (str, int, float))})
            f.write('[%s] %s.%s: %s %s []\n' % (mono_ts(t), ch, lvl, text, json.dumps(c, separators=(',', ':'))))


LOG = 'srv/shop/var/log/'
gen_monolog(LOG + 'prod.log', 9000, MONOLOG, spikes=(9, 12))
gen_monolog(LOG + 'dev.log', 2200, MONOLOG, spikes=(3,), level_boost={'DEBUG': 3, 'INFO': 0.6})
gen_monolog(LOG + 'messenger.log', 1400, [m for m in MONOLOG if m[1] in ('messenger', 'app')], spikes=(11,))
gen_monolog(LOG + 'security.log', 900, [m for m in MONOLOG if m[1] == 'security'], spikes=(5,))
gen_monolog(LOG + 'payment.log', 700, [m for m in MONOLOG if m[1] == 'payment'] + [MONOLOG[1]], spikes=(9,))

# deprecations
DEPR = ['Since symfony/framework-bundle 7.3: Not setting the "framework.property_info.with_constructor_extractor" option explicitly is deprecated.',
        'Since doctrine/orm 3.4: Not enabling native lazy objects is deprecated and will be impossible in Doctrine ORM 4.0.',
        'Since symfony/serializer 7.2: Passing a "Symfony\\Component\\Serializer\\Mapping\\ClassMetadata" is deprecated.',
        'Method "Twig\\Extension\\AbstractExtension::getFilters()" might add "array" as a native return type declaration in the future.']
with open(path(LOG + 'deprecation.log'), 'w') as f:
    for t in timeline(600):
        d = random.choice(DEPR)
        f.write('[%s] php.INFO: User Deprecated: %s {"exception":"[object] (ErrorException(code: 0): %s)"} []\n' % (mono_ts(t), d, d.replace('"', '\\"')))

# doctrine
SQL = [
    ('SELECT p0_.id, p0_.name, p0_.price FROM product p0_ WHERE p0_.category_id = ? ORDER BY p0_.created_at DESC LIMIT 24', lambda: [random.randint(1, 40)]),
    ('SELECT o0_.id, o0_.status, o0_.total FROM orders o0_ WHERE o0_.customer_id = ? AND o0_.status IN (?, ?)', lambda: [random.randint(100, 5000), 'paid', 'shipped']),
    ('UPDATE stock SET quantity = quantity - ? WHERE sku = ?', lambda: [random.randint(1, 3), sku()]),
    ('INSERT INTO order_item (order_id, sku, quantity, price) VALUES (?, ?, ?, ?)', lambda: [random.randint(20400, 21900), sku(), random.randint(1, 3), round(random.uniform(9, 199), 2)]),
    ('SELECT c0_.id, c0_.email FROM customer c0_ WHERE c0_.email = ? LIMIT 1', lambda: [random.choice(USERS)]),
]
with open(path(LOG + 'doctrine.log'), 'w') as f:
    for t in timeline(3000):
        q, params = random.choice(SQL)
        f.write('[%s] doctrine.DEBUG: %s {"sql": %s, "params": %s}\n' % (mono_ts(t), q, json.dumps(q), json.dumps(params())))

# php errors
PHPERR = [('PHP Warning', 'Undefined array key "variant" in /var/www/shop/src/Service/PriceCalculator.php on line 118'),
          ('PHP Notice', 'Only variables should be passed by reference in /var/www/shop/src/Feed/GoogleFeedExporter.php on line 52'),
          ('PHP Fatal error', 'Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes) in /var/www/shop/src/Export/OrderCsvExporter.php on line 77'),
          ('PHP Deprecated', 'strftime() is deprecated in /var/www/shop/src/Report/SalesReport.php on line 33')]
with open(path(LOG + 'php_errors.log'), 'w') as f:
    for t in timeline(400, spikes=(12,)):
        kind, msg = random.choices(PHPERR, [6, 3, 1, 4])[0]
        f.write('[%s] %s:  %s\n' % (mono_ts(t), kind, msg))

# json app log (api)
with open(path(LOG + 'api.json.log'), 'w') as f:
    for t in timeline(1600, spikes=(9,)):
        w, ch, lvl, msg, ctx = random.choices(MONOLOG, [m[0] for m in MONOLOG])[0]
        c = ctx()
        text = msg.format(**{k: v for k, v in c.items() if isinstance(v, (str, int, float))})
        f.write(json.dumps({'timestamp': t.isoformat(), 'level': lvl, 'channel': 'api', 'message': text, 'context': c}) + '\n')

# nginx access / error
UA = ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
      'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
      'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
      'Googlebot/2.1 (+http://www.google.com/bot.html)', 'curl/8.5.0']
with open(path('var/log/nginx/access.log'), 'w') as f:
    for t in timeline(8000, spikes=(9, 12)):
        status = random.choices([200, 301, 304, 404, 500, 502], [80, 4, 8, 5, 2, 1])[0]
        method = random.choices(['GET', 'POST'], [85, 15])[0]
        f.write('%s - - [%s] "%s %s HTTP/2.0" %d %d "-" "%s"\n' % (
            random.choice(IPS), t.strftime('%d/%b/%Y:%H:%M:%S %z'), method, random.choice(ROUTES), status,
            random.randint(320, 48000), random.choice(UA)))
NGERR = [('error', 'upstream timed out (110: Connection timed out) while reading response header from upstream, client: {ip}, server: shop.example.com, request: "GET /api/products HTTP/2.0", upstream: "fastcgi://unix:/run/php/php8.5-fpm.sock:", host: "shop.example.com"'),
         ('warn', 'an upstream response is buffered to a temporary file /var/cache/nginx/fastcgi_temp/3/01/0000000013 while reading upstream, client: {ip}, server: shop.example.com, request: "GET /catalog HTTP/2.0"'),
         ('error', 'open() "/var/www/shop/public/wp-login.php" failed (2: No such file or directory), client: {ip}, server: shop.example.com, request: "GET /wp-login.php HTTP/1.1"'),
         ('crit', 'connect() to unix:/run/php/php8.5-fpm.sock failed (11: Resource temporarily unavailable) while connecting to upstream, client: {ip}, server: shop.example.com')]
with open(path('var/log/nginx/error.log'), 'w') as f:
    for i, t in enumerate(timeline(500, spikes=(12,))):
        lvl, msg = random.choices(NGERR, [5, 4, 4, 1])[0]
        f.write('%s [%s] %d#%d: *%d %s\n' % (t.strftime('%Y/%m/%d %H:%M:%S'), lvl, 1200 + i % 4, 1200 + i % 4, 18000 + i, msg.format(ip=random.choice(IPS))))

# mysql
MY = [('Warning', 'MY-010055', 'Server', "IP address '172.18.0.9' could not be resolved: Name or service not known"),
      ('Note', 'MY-010914', 'Server', "Aborted connection 4812 to db: 'shop' user: 'shop' host: '172.18.0.5' (Got timeout reading communication packets)."),
      ('Warning', 'MY-013360', 'Server', "Plugin mysql_native_password reported: ''mysql_native_password' is deprecated and will be removed in a future release.'"),
      ('ERROR', 'MY-012574', 'InnoDB', 'Unable to lock ./ibdata1 error: 11'),
      ('System', 'MY-010931', 'Server', "/usr/sbin/mysqld: ready for connections. Version: '8.4.3'  socket: '/var/run/mysqld/mysqld.sock'  port: 3306")]
with open(path('var/log/mysql/error.log'), 'w') as f:
    for t in timeline(350):
        lvl, code, sub, msg = random.choices(MY, [4, 6, 2, 1, 1])[0]
        f.write('%sZ %d [%s] [%s] [%s] %s\n' % (t.astimezone(timezone.utc).strftime('%Y-%m-%dT%H:%M:%S.%f'), random.randint(0, 60), lvl, code, sub, msg))

# supervisor
SUP = [('INFO', 'spawned: \'messenger-consume_00\' with pid {pid}'), ('INFO', 'success: messenger-consume_00 entered RUNNING state, process has stayed up for > than 1 seconds (startsecs)'),
       ('WARN', 'exited: messenger-consume_01 (exit status 1; not expected)'), ('INFO', 'stopped: scheduler-run (terminated by SIGTERM)'),
       ('CRIT', 'reaped unknown pid {pid} (exit status 0)')]
with open(path('var/log/supervisor/supervisord.log'), 'w') as f:
    for t in timeline(300):
        lvl, msg = random.choices(SUP, [5, 5, 2, 2, 1])[0]
        f.write('%s,%03d %s %s\n' % (t.strftime('%Y-%m-%d %H:%M:%S'), t.microsecond // 1000, lvl, msg.format(pid=random.randint(1000, 40000))))

# syslog
SYS = ['CRON[{pid}]: (root) CMD (cd /var/www/shop && php bin/console app:sitemap:generate)',
       'systemd[1]: Started php8.5-fpm.service - The PHP 8.5 FastCGI Process Manager.',
       'kernel: [UFW BLOCK] IN=eth0 OUT= SRC=45.148.10.{n} DST=10.0.4.12 PROTO=TCP SPT=51234 DPT=22',
       'sshd[{pid}]: Accepted publickey for deploy from 10.0.4.2 port 51122 ssh2',
       'sshd[{pid}]: Invalid user admin from 45.148.10.{n} port 40122']
with open(path('var/log/syslog'), 'w') as f:
    for t in timeline(1200):
        f.write('%s web-01 %s\n' % (t.strftime('%b %d %H:%M:%S'), random.choice(SYS).format(pid=random.randint(1000, 40000), n=random.randint(2, 250))))

print('generated in', ROOT)

# php-fpm (modern syslog format), configured as an individual file
FPM = ['php-fpm[{pid}]: [WARNING] [pool www] server reached pm.max_children setting (20), consider raising it',
       'php-fpm[{pid}]: [NOTICE] fpm is running, pid {pid}',
       'php-fpm[{pid}]: [WARNING] [pool www] child {pid}, script \'/var/www/shop/public/index.php\' (request: "GET /index.php") executing too slow (5.214 sec), logging',
       'php-fpm[{pid}]: [NOTICE] [pool www] child {pid} exited with code 0 after 3600.012 seconds from start']
with open(path('var/log/php8.5-fpm.log'), 'w') as f:
    for t in timeline(450, spikes=(12,)):
        f.write('%s web-01 %s\n' % (t.isoformat(timespec='microseconds'), random.choice(FPM).format(pid=random.randint(1000, 40000))))
