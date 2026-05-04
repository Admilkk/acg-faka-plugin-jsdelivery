<?php
declare(strict_types=1);

return [
    [
        "title" => "Status",
        "name" => "STATUS",
        "type" => "switch",
        "text" => "Enable"
    ],
    [
        "title" => "Node Command",
        "name" => "NODE_BIN",
        "type" => "input",
        "placeholder" => "node",
        "tips" => "Node.js executable command or absolute path."
    ],
    [
        "title" => "Default Timeout",
        "name" => "DEFAULT_TIMEOUT",
        "type" => "input",
        "placeholder" => "8",
        "tips" => "Fallback timeout in seconds when a product has no custom timeout."
    ]
];
