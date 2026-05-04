<?php
declare(strict_types=1);

namespace Kernel\Exception {
    class JSONException extends \Exception
    {
    }
}

namespace Kernel\Annotation {
    #[\Attribute(\Attribute::TARGET_METHOD)]
    class Hook
    {
        public function __construct(...$args)
        {
        }
    }
}

namespace App\Consts {
    class Hook
    {
        public const HACK_SUBMIT_TAB = 'HACK_SUBMIT_TAB';
        public const ADMIN_VIEW_COMMODITY_FOOTER = 'ADMIN_VIEW_COMMODITY_FOOTER';
        public const USER_API_ORDER_PAY_AFTER = 'USER_API_ORDER_PAY_AFTER';
    }
}

namespace App\Util {
    class Plugin
    {
        public static array $configs = [];
        public static array $cache = [];
        public static array $logs = [];

        public static function getConfig(string $pluginName): array
        {
            return self::$configs[$pluginName] ?? [];
        }

        public static function getCache(string $pluginName, string $dbName, string $key): ?array
        {
            return self::$cache[$pluginName][$dbName][$key] ?? null;
        }

        public static function setCache(string $pluginName, string $dbName, string $key, array $value): void
        {
            self::$cache[$pluginName][$dbName][$key] = $value;
        }

        public static function log(string $pluginName, string $message): void
        {
            self::$logs[] = [
                'plugin' => $pluginName,
                'message' => $message
            ];
        }
    }
}

namespace App\Model {
    class Commodity
    {
        public int $id = 0;
        public string $name = '';
        public float $price = 0.0;
        public float $user_price = 0.0;
        public int $delivery_way = 0;
        public int $stock = 0;
        public int $owner = 0;

        public function __construct(array $data = [])
        {
            foreach ($data as $key => $value) {
                $this->{$key} = $value;
            }
        }
    }

    class Order
    {
        public int $id = 0;
        public string $trade_no = '';
        public float $amount = 0.0;
        public string $contact = '';
        public string $password = '';
        public int $card_num = 0;
        public int $create_device = 0;
        public int $delivery_status = 0;
        public string $secret = '';
        public string $widget = '';
        public string $create_time = '';
        public string $pay_time = '';
        public array $sku = [];
        public bool $saved = false;

        public function __construct(array $data = [])
        {
            foreach ($data as $key => $value) {
                $this->{$key} = $value;
            }
        }

        public function save(): void
        {
            $this->saved = true;
        }
    }
}

namespace {
    use App\Model\Commodity;
    use App\Model\Order;
    use App\Plugin\JsDelivery\Hook\Main;
    use App\Plugin\JsDelivery\Service\JsDeliveryService;
    use App\Util\Plugin as PluginStore;

    if (!defined('BASE_PATH')) {
        define('BASE_PATH', dirname(__DIR__, 4));
    }

    require_once BASE_PATH . '/app/Plugin/JsDelivery/Service/JsDeliveryService.php';
    require_once BASE_PATH . '/app/Plugin/JsDelivery/Hook/Main.php';

    final class FakePay
    {
        public function __construct(private readonly array $payload)
        {
        }

        public function toArray(): array
        {
            return $this->payload;
        }
    }

    function assertSameValue(mixed $expected, mixed $actual, string $label): void
    {
        if ($expected !== $actual) {
            $logText = '';
            if (\App\Util\Plugin::$logs !== []) {
                $logText = ' logs=' . json_encode(\App\Util\Plugin::$logs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            throw new RuntimeException(sprintf(
                '%s failed: expected=%s actual=%s%s',
                $label,
                var_export($expected, true),
                var_export($actual, true),
                $logText
            ));
        }
    }

    function makeCommodity(int $id, string $name): Commodity
    {
        return new Commodity([
            'id' => $id,
            'name' => $name,
            'price' => 100.0,
            'user_price' => 88.0,
            'delivery_way' => 1,
            'stock' => 99,
            'owner' => 1
        ]);
    }

    function makeOrder(int $id, string $tradeNo, array $widget, array $extra = []): Order
    {
        return new Order(array_merge([
            'id' => $id,
            'trade_no' => $tradeNo,
            'amount' => 88.8,
            'contact' => 'demo@example.com',
            'password' => 'not-used',
            'card_num' => 1,
            'create_device' => 2,
            'delivery_status' => 0,
            'secret' => '',
            'widget' => json_encode($widget, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'create_time' => '2026-05-04 22:00:00',
            'pay_time' => '2026-05-04 22:01:00',
            'sku' => [
                ['value' => 'gold']
            ]
        ], $extra));
    }

    function configurePlugin(string $nodeBin): void
    {
        PluginStore::$configs[JsDeliveryService::PLUGIN_NAME] = [
            'NODE_BIN' => $nodeBin,
            'DEFAULT_TIMEOUT' => '8'
        ];
    }

    function configureCommodityScript(int $commodityId, bool $enabled, string $script, string $timeout = ''): void
    {
        JsDeliveryService::saveCommodityConfig($commodityId, [
            'enabled' => $enabled ? 1 : 0,
            'timeout' => $timeout,
            'script' => $script
        ]);
    }

    $nodeBin = trim((string)(getenv('JSDELIVERY_NODE_BIN') ?: 'node'));
    if ($nodeBin === '') {
        throw new RuntimeException('Node.js command is empty');
    }

    configurePlugin($nodeBin);

    $hook = new Main();
    $results = [];

    $commodityA = makeCommodity(101, 'Product A');
    configureCommodityScript(
        101,
        true,
        <<<'JS'
module.exports = async (context) => {
  const account = context.widget_values.account || "";
  const server = context.widget_values.server || "";
  return {
    action: "deliver",
    secret: `ACC=${account};SERVER=${server}`
  };
};
JS
    );
    $orderA = makeOrder(5001, 'TRADE-A', [
        'account' => ['value' => 'u001'],
        'server' => ['value' => 'cn-1']
    ]);
    $hook->orderPayAfter($commodityA, $orderA, new FakePay(['channel' => 'mock']));
    assertSameValue('ACC=u001;SERVER=cn-1', $orderA->secret, 'scenario_a_secret');
    assertSameValue(1, $orderA->delivery_status, 'scenario_a_status');
    assertSameValue(true, $orderA->saved, 'scenario_a_saved');
    $results[] = 'PASS A: widget_values 可读取并生成发货内容';

    $commodityB = makeCommodity(202, 'Product B');
    configureCommodityScript(
        202,
        true,
        <<<'JS'
module.exports = async (context) => {
  return "SKU=" + (context.order.sku[0]?.value || "none") + "|CONTACT=" + context.contact;
};
JS
    );
    $orderB = makeOrder(5002, 'TRADE-B', [
        'account' => ['value' => 'u002']
    ], [
        'contact' => 'b@example.com'
    ]);
    $hook->orderPayAfter($commodityB, $orderB, new FakePay(['channel' => 'mock']));
    assertSameValue('SKU=gold|CONTACT=b@example.com', $orderB->secret, 'scenario_b_secret');
    assertSameValue(1, $orderB->delivery_status, 'scenario_b_status');
    $results[] = 'PASS B: 不同商品可绑定不同 JS 脚本';

    $commodityC = makeCommodity(303, 'Product C');
    configureCommodityScript(
        303,
        true,
        <<<'JS'
module.exports = async (context) => {
  if ((context.widget_values.channel || "") === "manual") {
    return {
      action: "pending",
      secret: "WAIT_MANUAL"
    };
  }
  return {
    action: "deliver",
    secret: "AUTO_READY"
  };
};
JS
    );
    $orderC = makeOrder(5003, 'TRADE-C', [
        'channel' => ['value' => 'manual']
    ]);
    $hook->orderPayAfter($commodityC, $orderC, new FakePay(['channel' => 'mock']));
    assertSameValue('WAIT_MANUAL', $orderC->secret, 'scenario_c_secret');
    assertSameValue(0, $orderC->delivery_status, 'scenario_c_status');
    $results[] = 'PASS C: 脚本可返回 pending，订单保持待处理';

    $commodityD = makeCommodity(404, 'Product D');
    configureCommodityScript(404, false, 'module.exports = async () => "SHOULD_NOT_RUN";');
    $orderD = makeOrder(5004, 'TRADE-D', [
        'account' => ['value' => 'u004']
    ]);
    $hook->orderPayAfter($commodityD, $orderD, new FakePay(['channel' => 'mock']));
    assertSameValue('', $orderD->secret, 'scenario_d_secret');
    assertSameValue(0, $orderD->delivery_status, 'scenario_d_status');
    assertSameValue(false, $orderD->saved, 'scenario_d_saved');
    $results[] = 'PASS D: 未启用商品不会执行脚本';

    echo "JsDelivery pseudo validation passed.\n";
    foreach ($results as $line) {
        echo $line . "\n";
    }

    if (PluginStore::$logs !== []) {
        echo "Captured logs:\n";
        foreach (PluginStore::$logs as $log) {
            echo sprintf('- [%s] %s', $log['plugin'], $log['message']) . "\n";
        }
    }
}
