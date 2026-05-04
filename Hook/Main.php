<?php
declare(strict_types=1);

namespace App\Plugin\JsDelivery\Hook;

use App\Consts\Hook as HookPoint;
use App\Plugin\JsDelivery\Service\JsDeliveryService;
use App\Util\Plugin as PluginLogger;
use Kernel\Annotation\Hook;
use Kernel\Annotation\Plugin as PluginState;

class Main
{
    #[PluginState(state: PluginState::START)]
    public function onStart(): void
    {
        JsDeliveryService::trace("lifecycle_start", JsDeliveryService::diagnoseHookState());
    }

    #[PluginState(state: PluginState::STOP)]
    public function onStop(): void
    {
        JsDeliveryService::trace("lifecycle_stop", JsDeliveryService::diagnoseHookState());
    }

    #[PluginState(state: PluginState::SAVE_CONFIG)]
    public function onSaveConfig(string $pluginName, array $map): void
    {
        JsDeliveryService::trace("lifecycle_save_config", [
            "plugin" => $pluginName,
            "map_keys" => array_keys($map),
            "diagnose" => JsDeliveryService::diagnoseHookState()
        ]);
    }

    #[Hook(point: HookPoint::HACK_SUBMIT_TAB)]
    public function commodityTab()
    {
        JsDeliveryService::trace("hook_hit", [
            "hook" => "HACK_SUBMIT_TAB"
        ]);

        return [
            "submit" => "/admin/api/commodity/save",
            "code" => json_encode([
                "name" => "JS Delivery",
                "form" => [
                    [
                        "title" => "Enable JS Delivery",
                        "name" => "plugin_js_delivery_enabled",
                        "type" => "switch",
                        "text" => "Enable",
                        "tips" => "Enable per-product Node.js delivery script."
                    ],
                    [
                        "title" => "Script Timeout",
                        "name" => "plugin_js_delivery_timeout",
                        "type" => "input",
                        "placeholder" => "Use plugin default",
                        "tips" => "Timeout in seconds for this product."
                    ],
                    [
                        "title" => "Node Script",
                        "name" => "plugin_js_delivery_script",
                        "type" => "textarea",
                        "height" => 360,
                        "placeholder" => "module.exports = async (context) => ({ action: 'deliver', secret: 'ok' });",
                        "tips" => "This script is stored per product and executed after payment."
                    ]
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ];
    }

    #[Hook(point: HookPoint::ADMIN_VIEW_COMMODITY_FOOTER)]
    public function commodityFooter()
    {
        JsDeliveryService::trace("hook_hit", [
            "hook" => "ADMIN_VIEW_COMMODITY_FOOTER"
        ]);
        return '<script src="' . Plugin("JsDelivery", "Static/admin.js", DEBUG) . '"></script>';
    }

    #[Hook(point: HookPoint::USER_API_ORDER_PAY_AFTER)]
    public function orderPayAfter($commodity, $order, $pay)
    {
        try {
            JsDeliveryService::trace("hook_hit", [
                "hook" => "USER_API_ORDER_PAY_AFTER",
                "trade_no" => (string)$order->trade_no,
                "commodity_id" => (int)$commodity->id
            ]);
            $result = JsDeliveryService::executeForOrder($commodity, $order, $pay);
            if ($result === null) {
                return;
            }

            if (array_key_exists("secret", $result)) {
                $order->secret = (string)$result["secret"];
            }

            if (array_key_exists("delivery_status", $result)) {
                $order->delivery_status = (int)$result["delivery_status"];
            }

            $order->save();
        } catch (\Throwable $e) {
            PluginLogger::log(JsDeliveryService::PLUGIN_NAME, sprintf(
                "trade=%s commodity=%d script_error=%s",
                (string)$order->trade_no,
                (int)$commodity->id,
                $e->getMessage()
            ));
        }
    }
}
