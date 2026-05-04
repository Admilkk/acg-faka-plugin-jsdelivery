# JS Script Delivery

这个插件给商品增加一个“脚本发货”页签。

启用后：

1. 商品保存时会自动切换成主系统的“手动发货”模式，避免先消耗本地卡密。
2. 用户支付成功后，插件会调用 `Node.js` 执行你写的 JS。
3. 脚本可以读取订单来源控件，也就是商品 `widget` 保存到订单里的内容。

## 服务器要求

- 服务器必须安装 `Node.js`
- 插件配置里的 `Node命令` 要能直接执行，例如：
  - `node`
  - `C:\Program Files\nodejs\node.exe`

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

它是把来源信息控件里的值拍平后的对象，方便直接读取。

例如商品控件里有：

- `account`
- `server`

那么脚本里可以直接这样用：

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

如果返回：

```js
{
  action: "pending",
  secret: "已提交到上游，请稍后查询"
}
```

订单会保留待处理状态。

## 示例：按来源信息发不同内容

```js
module.exports = async (context) => {
  const channel = context.widget_values.channel || "";

  if (channel === "a") {
    return {
      action: "deliver",
      secret: "渠道A发货结果"
    };
  }

  if (channel === "b") {
    return {
      action: "deliver",
      secret: "渠道B发货结果"
    };
  }

  return {
    action: "pending",
    secret: "未匹配到渠道规则，请人工处理"
  };
};
```
