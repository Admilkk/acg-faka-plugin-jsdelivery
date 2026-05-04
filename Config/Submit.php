<?php
declare(strict_types=1);

return [
    [
        "title" => "插件状态",
        "name" => "STATUS",
        "type" => "switch",
        "text" => "启用"
    ],
    [
        "title" => "Node 命令",
        "name" => "NODE_BIN",
        "type" => "input",
        "placeholder" => "node",
        "tips" => "填写 node 可执行命令或绝对路径，例如 node、/usr/bin/node、C:\\\\Program Files\\\\nodejs\\\\node.exe。"
    ],
    [
        "title" => "默认超时秒数",
        "name" => "DEFAULT_TIMEOUT",
        "type" => "input",
        "placeholder" => "8",
        "tips" => "商品未单独设置超时时，使用这里的秒数。建议 5 到 15 秒。"
    ],
    [
        "title" => "调试日志",
        "name" => "DEBUG_LOG",
        "type" => "switch",
        "text" => "开启",
        "tips" => "开启后会把 hook 命中、配置保存、脚本执行和异常写入 app/Plugin/JsDelivery/runtime.log。"
    ]
];
