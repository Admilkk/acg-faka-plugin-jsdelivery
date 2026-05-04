<?php
declare(strict_types=1);

namespace App\Plugin\JsDelivery\Service;

use App\Consts\Hook as HookPoint;
use App\Model\Commodity;
use App\Model\Order;
use App\Util\Plugin as PluginStore;
use Kernel\Exception\JSONException;
use Kernel\Plugin\Hook as HookStore;

class JsDeliveryService
{
    public const PLUGIN_NAME = "JsDelivery";
    private const DB_NAME = "commodity";

    /**
     * @throws JSONException
     */
    public static function getCommodityConfig(int $commodityId): array
    {
        $config = PluginStore::getCache(self::PLUGIN_NAME, self::DB_NAME, (string)$commodityId) ?? [];
        $payload = [
            "enabled" => (int)($config["enabled"] ?? 0),
            "timeout" => (string)($config["timeout"] ?? ""),
            "script" => (string)($config["script"] ?? "")
        ];
        self::trace("commodity_config_read", [
            "commodity_id" => $commodityId,
            "enabled" => $payload["enabled"],
            "timeout" => $payload["timeout"],
            "script_length" => strlen($payload["script"])
        ]);
        return $payload;
    }

    /**
     * @throws JSONException
     */
    public static function saveCommodityConfig(int $commodityId, array $config): void
    {
        $payload = [
            "enabled" => (int)($config["enabled"] ?? 0),
            "timeout" => (string)($config["timeout"] ?? ""),
            "script" => (string)($config["script"] ?? "")
        ];
        PluginStore::setCache(self::PLUGIN_NAME, self::DB_NAME, (string)$commodityId, $payload);
        self::trace("commodity_config_saved", [
            "commodity_id" => $commodityId,
            "enabled" => $payload["enabled"],
            "timeout" => $payload["timeout"],
            "script_length" => strlen($payload["script"])
        ]);
    }

    /**
     * @throws JSONException
     */
    public static function executeForOrder(Commodity $commodity, Order $order, mixed $pay): ?array
    {
        $config = self::getCommodityConfig((int)$commodity->id);
        if ((int)$config["enabled"] !== 1) {
            self::trace("order_skip", [
                "trade_no" => (string)$order->trade_no,
                "commodity_id" => (int)$commodity->id,
                "reason" => "commodity_not_enabled"
            ]);
            return null;
        }

        $script = trim((string)$config["script"]);
        if ($script === "") {
            self::trace("order_skip", [
                "trade_no" => (string)$order->trade_no,
                "commodity_id" => (int)$commodity->id,
                "reason" => "empty_script"
            ]);
            return null;
        }

        $timeout = self::resolveTimeout($config);
        $context = self::buildContext($commodity, $order, $pay);
        self::trace("order_execute_begin", [
            "trade_no" => (string)$order->trade_no,
            "commodity_id" => (int)$commodity->id,
            "timeout" => $timeout,
            "script_hash" => md5($script)
        ]);
        $result = self::runNodeScript($script, $context, $timeout);
        $normalized = self::normalizeResult($result, $order);
        self::trace("order_execute_end", [
            "trade_no" => (string)$order->trade_no,
            "commodity_id" => (int)$commodity->id,
            "result" => $normalized
        ]);
        return $normalized;
    }

    private static function buildContext(Commodity $commodity, Order $order, mixed $pay): array
    {
        $widget = self::decodeJson((string)$order->widget);
        $widgetValues = [];
        foreach ($widget as $name => $item) {
            if (is_array($item) && array_key_exists("value", $item)) {
                $widgetValues[$name] = $item["value"];
                continue;
            }
            $widgetValues[$name] = $item;
        }

        return [
            "trade_no" => (string)$order->trade_no,
            "contact" => (string)$order->contact,
            "password" => (string)$order->password,
            "card_num" => (int)$order->card_num,
            "create_device" => (int)$order->create_device,
            "delivery_status" => (int)$order->delivery_status,
            "secret" => (string)$order->secret,
            "widget" => $widget,
            "widget_values" => $widgetValues,
            "order" => [
                "id" => (int)$order->id,
                "trade_no" => (string)$order->trade_no,
                "amount" => (float)$order->amount,
                "contact" => (string)$order->contact,
                "password" => (string)$order->password,
                "card_num" => (int)$order->card_num,
                "create_device" => (int)$order->create_device,
                "create_time" => (string)$order->create_time,
                "pay_time" => (string)$order->pay_time,
                "sku" => is_array($order->sku) ? $order->sku : [],
                "widget" => $widget,
                "widget_values" => $widgetValues
            ],
            "commodity" => [
                "id" => (int)$commodity->id,
                "name" => (string)$commodity->name,
                "price" => (float)$commodity->price,
                "user_price" => (float)$commodity->user_price,
                "delivery_way" => (int)$commodity->delivery_way,
                "stock" => (int)$commodity->stock,
                "owner" => (int)$commodity->owner
            ],
            "pay" => is_object($pay) && method_exists($pay, "toArray") ? $pay->toArray() : []
        ];
    }

    private static function normalizeResult(mixed $result, Order $order): ?array
    {
        if (is_string($result)) {
            return [
                "secret" => $result,
                "delivery_status" => 1
            ];
        }

        if (!is_array($result)) {
            return null;
        }

        $currentSecret = (string)$order->secret;
        $payload = [];
        $secret = $result["secret"] ?? $result["content"] ?? $result["message"] ?? null;
        if ($secret !== null) {
            $payload["secret"] = (string)$secret;
        }

        if (array_key_exists("delivery_status", $result)) {
            $payload["delivery_status"] = (int)$result["delivery_status"];
        } else {
            $action = strtolower((string)($result["action"] ?? ""));
            if ($action === "pending") {
                $payload["delivery_status"] = 0;
            } elseif ($action === "deliver" || $action === "reply") {
                $payload["delivery_status"] = 1;
            }
        }

        if (empty($payload)) {
            return null;
        }

        if (!array_key_exists("secret", $payload)) {
            $payload["secret"] = $currentSecret;
        }

        return $payload;
    }

    /**
     * @throws JSONException
     */
    private static function resolveTimeout(array $commodityConfig): int
    {
        $pluginConfig = PluginStore::getConfig(self::PLUGIN_NAME);
        $timeout = trim((string)($commodityConfig["timeout"] ?? ""));
        if ($timeout === "") {
            $timeout = trim((string)($pluginConfig["DEFAULT_TIMEOUT"] ?? "8"));
        }

        $seconds = is_numeric($timeout) ? (int)$timeout : 8;
        return max(1, min(60, $seconds));
    }

    /**
     * @throws JSONException
     */
    private static function getNodeBin(): string
    {
        $pluginConfig = PluginStore::getConfig(self::PLUGIN_NAME);
        $nodeBin = trim((string)($pluginConfig["NODE_BIN"] ?? "node"));
        return $nodeBin === "" ? "node" : $nodeBin;
    }

    /**
     * @throws JSONException
     */
    private static function runNodeScript(string $script, array $context, int $timeout): mixed
    {
        $runtimeDir = self::ensureRuntimeDir();
        $scriptDir = $runtimeDir . DIRECTORY_SEPARATOR . "scripts";
        if (!is_dir($scriptDir)) {
            mkdir($scriptDir, 0777, true);
        }

        $scriptHash = md5($script);
        $scriptPath = $scriptDir . DIRECTORY_SEPARATOR . $scriptHash . ".cjs";
        if (!file_exists($scriptPath) || file_get_contents($scriptPath) !== $script) {
            file_put_contents($scriptPath, $script);
        }

        $payloadPath = tempnam($runtimeDir, "payload_");
        if ($payloadPath === false) {
            throw new \RuntimeException("Unable to create payload file");
        }

        file_put_contents($payloadPath, json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $runnerPath = BASE_PATH . "/app/Plugin/" . self::PLUGIN_NAME . "/Runner/execute.cjs";
        $command = [
            self::getNodeBin(),
            $runnerPath,
            $scriptPath,
            $payloadPath
        ];
        self::trace("node_process_spawn", [
            "command" => $command,
            "timeout" => $timeout,
            "script_hash" => $scriptHash
        ]);

        $descriptors = [
            1 => ["pipe", "w"],
            2 => ["pipe", "w"]
        ];
        $options = DIRECTORY_SEPARATOR === "\\" ? ["bypass_shell" => true] : [];

        $process = proc_open($command, $descriptors, $pipes, BASE_PATH, null, $options);
        if (!is_resource($process)) {
            unlink($payloadPath);
            throw new \RuntimeException("Unable to start Node.js process");
        }

        $stdout = "";
        $stderr = "";
        $exitCode = 0;
        $closed = false;

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $start = microtime(true);
        try {
            while (true) {
                $status = proc_get_status($process);
                $stdout .= stream_get_contents($pipes[1]);
                $stderr .= stream_get_contents($pipes[2]);

                if (!$status["running"]) {
                    break;
                }

                if ((microtime(true) - $start) >= $timeout) {
                    proc_terminate($process);
                    throw new \RuntimeException("JS script execution timed out");
                }

                usleep(100000);
            }

            $stdout .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);

            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            $closed = true;
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            if (!$closed && is_resource($process)) {
                proc_close($process);
            }

            if (file_exists($payloadPath)) {
                unlink($payloadPath);
            }
        }

        $response = json_decode(trim($stdout), true);
        if (is_array($response) && ($response["ok"] ?? false) === true) {
            self::trace("node_process_success", [
                "script_hash" => $scriptHash,
                "stdout" => trim($stdout),
                "stderr" => trim($stderr),
                "exit_code" => $exitCode
            ]);
            return $response["result"] ?? null;
        }

        $message = "JS script execution failed";
        if (is_array($response) && isset($response["error"]["message"])) {
            $message = (string)$response["error"]["message"];
        } elseif (trim($stderr) !== "") {
            $message = trim($stderr);
        } elseif (trim($stdout) !== "") {
            $message = trim($stdout);
        } elseif ($exitCode !== 0) {
            $message = "Node.js exited with code {$exitCode}";
        }

        self::trace("node_process_error", [
            "script_hash" => $scriptHash,
            "stdout" => trim($stdout),
            "stderr" => trim($stderr),
            "exit_code" => $exitCode,
            "message" => $message
        ]);

        throw new \RuntimeException($message);
    }

    private static function ensureRuntimeDir(): string
    {
        $path = BASE_PATH . "/app/Plugin/" . self::PLUGIN_NAME . "/runtime";
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        return $path;
    }

    private static function decodeJson(string $json): array
    {
        if ($json === "") {
            return [];
        }

        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function trace(string $event, array $context = []): void
    {
        try {
            if (!self::isDebugLogEnabled()) {
                return;
            }

            PluginStore::log(self::PLUGIN_NAME, $event . " " . self::stringify($context));
        } catch (\Throwable) {
        }
    }

    private static function isDebugLogEnabled(): bool
    {
        try {
            $config = PluginStore::getConfig(self::PLUGIN_NAME);
            return (int)($config["DEBUG_LOG"] ?? 1) === 1;
        } catch (\Throwable) {
            return true;
        }
    }

    private static function stringify(array $context): string
    {
        $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? "{}" : $json;
    }

    public static function diagnoseHookState(): array
    {
        $configPath = BASE_PATH . "/app/Plugin/" . self::PLUGIN_NAME . "/Config/Config.php";
        $hookCachePath = BASE_PATH . "/runtime/plugin/hook";
        $namespace = "App\\Plugin\\JsDelivery\\Hook\\Main";

        try {
            $hookStore = HookStore::inst();
            $registered = [
                "commodityTab" => $hookStore->exist(self::PLUGIN_NAME, HookPoint::HACK_SUBMIT_TAB, $namespace, "commodityTab"),
                "commodityFooter" => $hookStore->exist(self::PLUGIN_NAME, HookPoint::ADMIN_VIEW_COMMODITY_FOOTER, $namespace, "commodityFooter"),
                "orderPayAfter" => $hookStore->exist(self::PLUGIN_NAME, HookPoint::USER_API_ORDER_PAY_AFTER, $namespace, "orderPayAfter")
            ];
        } catch (\Throwable $e) {
            $registered = [
                "error" => $e->getMessage()
            ];
        }

        return [
            "config_exists" => file_exists($configPath),
            "config_writable" => is_writable($configPath),
            "hook_cache_exists" => file_exists($hookCachePath),
            "hook_cache_writable" => file_exists($hookCachePath) ? is_writable($hookCachePath) : is_writable(dirname($hookCachePath)),
            "hook_registered" => $registered
        ];
    }
}
