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
