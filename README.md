# JsDelivery

Per-product Node.js delivery script plugin for `acg-faka`.

## Features

- Each commodity has its own script
- Reads `order.widget` and exposes flattened `widget_values`
- Executes Node.js after payment
- Script decides returned secret and delivery status

## Install

Clone this repository into:

```text
app/Plugin/JsDelivery
```

## Notes

- Global plugin config only stores `NODE_BIN` and `DEFAULT_TIMEOUT`
- Script storage is per commodity
- Debug log file: `app/Plugin/JsDelivery/runtime.log`
- If the hook still does not fire, save any plugin config once and check `lifecycle_*` entries in the log
- If your current `acg-faka` build does not return commodity `id` after creating a new commodity, save the commodity first, then reopen it once to bind the cached script draft

## Script Example

```js
module.exports = async (context) => {
  const account = context.widget_values.account || "";
  return {
    action: "deliver",
    secret: "account=" + account
  };
};
```

## Pseudo Validation

Run a local pseudo-flow validation without booting the full site:

```bash
php app/Plugin/JsDelivery/tools/pseudo_validate.php
```

Optional:

```bash
JSDELIVERY_NODE_BIN=/usr/bin/node php app/Plugin/JsDelivery/tools/pseudo_validate.php
```
