const fs = require("fs");
const path = require("path");
const util = require("util");

const writeLog = (level, args) => {
  const text = args.map((item) => {
    if (typeof item === "string") {
      return item;
    }
    return util.inspect(item, { depth: 4, breakLength: 120 });
  }).join(" ");
  process.stderr.write(`[${level}] ${text}\n`);
};

console.log = (...args) => writeLog("log", args);
console.warn = (...args) => writeLog("warn", args);
console.error = (...args) => writeLog("error", args);

(async () => {
  const scriptPath = process.argv[2];
  const payloadPath = process.argv[3];

  if (!scriptPath || !payloadPath) {
    throw new Error("Missing scriptPath or payloadPath");
  }

  const payloadRaw = fs.readFileSync(payloadPath, "utf8");
  const context = payloadRaw ? JSON.parse(payloadRaw) : {};
  let handler = require(path.resolve(scriptPath));
  handler = handler && handler.default ? handler.default : handler;

  if (typeof handler !== "function") {
    throw new Error("JS script must export a function: module.exports = async (context) => { ... }");
  }

  const result = await handler(context);
  process.stdout.write(JSON.stringify({
    ok: true,
    result
  }));
})().catch((error) => {
  process.stdout.write(JSON.stringify({
    ok: false,
    error: {
      message: error && error.message ? error.message : String(error),
      stack: error && error.stack ? error.stack : ""
    }
  }));
  process.exitCode = 1;
});
