# JS Script Delivery

这个插件给商品增加一个“脚本发货”能力。

启用后：

1. 每个商品都可以单独保存一份 JS 脚本。
2. 用户支付成功后，插件会调用 `Node.js` 执行该商品对应的脚本。
3. 脚本可以读取订单来源信息，也就是商品 `widget` 保存到订单里的内容。

## 服务器要求

- 服务器必须安装 `Node.js`
- 插件配置里的 `Node Command` 必须可执行，例如：
  - `node`
  - `/usr/bin/node`
  - `C:\Program Files\nodejs\node.exe`

## 配置说明

全局插件配置只保存两项：

- `NODE_BIN`：Node.js 命令或绝对路径
- `DEFAULT_TIMEOUT`：默认超时秒数

每个商品单独保存三项：

- 是否启用脚本发货
- 当前商品脚本超时
- 当前商品 JS 脚本内容

## 脚本格式

脚本必须导出一个函数：

```js
module.exports = async (context) => {
  return {
    action: "deliver",
    secret: "发货内容"
  };
};
```

也可以直接返回字符串：

```js
module.exports = async (context) => {
  return "这是最终发货内容";
};
```

## 可用上下文

`context` 里主要有这些字段：

- `context.trade_no`
- `context.contact`
- `context.password`
- `context.card_num`
- `context.widget`
- `context.widget_values`
- `context.order`
- `context.commodity`
- `context.pay`

其中最常用的是：

```js
context.widget_values
```

它会把来源信息控件里的值拍平成一个普通对象，方便直接读取。

例如商品来源信息里有：

- `account`
- `server`

那么脚本里可以直接这样写：

```js
module.exports = async (context) => {
  const account = context.widget_values.account || "";
  const server = context.widget_values.server || "";

  return {
    action: "deliver",
    secret: `账号: ${account}\n分区: ${server}\n卡密: DEMO-123456`
  };
};
```

## 返回格式

推荐返回对象：

```js
{
  action: "deliver",
  secret: "最终发货内容",
  delivery_status: 1
}
```

支持的行为：

- `action: "deliver"`：标记为已发货
- `action: "reply"`：同样会回填内容，并标记为已发货
- `action: "pending"`：保留待处理状态

例如：

```js
{
  action: "pending",
  secret: "已提交到上游，请稍后查询"
}
```

订单会保持待处理状态。

## 示例：按来源信息返回不同结果

```js
module.exports = async (context) => {
  const channel = context.widget_values.channel || "";

  if (channel === "a") {
    return {
      action: "deliver",
      secret: "渠道 A 发货结果"
    };
  }

  if (channel === "b") {
    return {
      action: "deliver",
      secret: "渠道 B 发货结果"
    };
  }

  return {
    action: "pending",
    secret: "未匹配到渠道规则，请人工处理"
  };
};
```

## 本地伪流程验证

如果要在站点目录里做一次本地验证，可以执行：

```bash
php app/Plugin/JsDelivery/tools/pseudo_validate.php
```
