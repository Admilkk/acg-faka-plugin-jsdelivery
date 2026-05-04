<?php
declare(strict_types=1);

namespace App\Plugin\JsDelivery\Controller\Api;

use App\Controller\Base\API\ManagePlugin;
use App\Interceptor\ManageSession;
use App\Model\Commodity;
use App\Plugin\JsDelivery\Service\JsDeliveryService;
use Kernel\Annotation\Interceptor;
use Kernel\Context\Interface\Request;
use Kernel\Exception\JSONException;
use Kernel\Waf\Filter;

#[Interceptor([ManageSession::class], Interceptor::TYPE_API)]
class CommodityConfig extends ManagePlugin
{
    /**
     * @throws JSONException
     */
    public function get(Request $request): array
    {
        $commodityId = (int)($request->post("commodity_id") ?: $request->get("commodity_id"));
        if ($commodityId < 1) {
            throw new JSONException("Commodity ID is required");
        }

        if (!Commodity::query()->where("id", $commodityId)->exists()) {
            throw new JSONException("Commodity does not exist");
        }

        return $this->json(200, "success", JsDeliveryService::getCommodityConfig($commodityId));
    }

    /**
     * @throws JSONException
     */
    public function save(Request $request): array
    {
        $map = $request->post(flags: Filter::NORMAL);
        $commodityId = (int)($map["commodity_id"] ?? 0);

        if ($commodityId < 1) {
            throw new JSONException("Commodity ID is required");
        }

        if (!Commodity::query()->where("id", $commodityId)->exists()) {
            throw new JSONException("Commodity does not exist");
        }

        $enabled = (int)($map["enabled"] ?? 0) === 1;
        $script = trim((string)($map["script"] ?? ""));
        $timeout = trim((string)($map["timeout"] ?? ""));

        if ($enabled && $script === "") {
            throw new JSONException("Script is required when JS delivery is enabled");
        }

        if ($timeout !== "" && (!is_numeric($timeout) || (int)$timeout < 1 || (int)$timeout > 60)) {
            throw new JSONException("Timeout must be an integer between 1 and 60");
        }

        JsDeliveryService::saveCommodityConfig($commodityId, [
            "enabled" => $enabled ? 1 : 0,
            "timeout" => $timeout === "" ? "" : (string)(int)$timeout,
            "script" => $script
        ]);

        return $this->json(200, "Configuration saved", [
            "commodity_id" => $commodityId
        ]);
    }
}
