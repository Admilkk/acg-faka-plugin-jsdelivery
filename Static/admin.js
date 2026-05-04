(() => {
  if (window.__jsDeliveryAdminPatched) {
    return;
  }

  window.__jsDeliveryAdminPatched = true;

  const SAVE_URL = "/admin/api/commodity/save";
  const CONFIG_GET_URL = "/plugin/JsDelivery/api/commodityConfig/get";
  const CONFIG_SAVE_URL = "/plugin/JsDelivery/api/commodityConfig/save";
  const FIELD_ENABLED = "plugin_js_delivery_enabled";
  const FIELD_TIMEOUT = "plugin_js_delivery_timeout";
  const FIELD_SCRIPT = "plugin_js_delivery_script";
  const DRAFT_PREFIX = "jsdelivery:draft:";

  const normalizeEnabled = (value) => {
    if (value === true || value === 1 || value === "1" || value === "on") {
      return 1;
    }
    return 0;
  };

  const buildDraftKey = (source = {}) => {
    return [
      source.name || "",
      source.category_id || "",
      source.price || "",
      source.user_price || ""
    ].join("|");
  };

  const saveDraft = (source, payload) => {
    const key = buildDraftKey(source);
    if (!key.replace(/\|/g, "")) {
      return;
    }
    sessionStorage.setItem(DRAFT_PREFIX + key, JSON.stringify(payload));
  };

  const getDraft = (source) => {
    const key = buildDraftKey(source);
    const raw = sessionStorage.getItem(DRAFT_PREFIX + key);
    if (!raw) {
      return null;
    }
    try {
      return JSON.parse(raw);
    } catch (e) {
      sessionStorage.removeItem(DRAFT_PREFIX + key);
      return null;
    }
  };

  const clearDraft = (source) => {
    const key = buildDraftKey(source);
    sessionStorage.removeItem(DRAFT_PREFIX + key);
  };

  const applyConfig = (unique, config) => {
    const root = $(`.component-popup.${unique}`);
    if (!root.length) {
      return;
    }

    const enabled = normalizeEnabled(config.enabled);
    root.find(`[name="${FIELD_ENABLED}"]`).prop("checked", enabled === 1);
    root.find(`[name="${FIELD_TIMEOUT}"]`).val(config.timeout || "");
    root.find(`[name="${FIELD_SCRIPT}"]`).val(config.script || "");

    if (window.layui && layui.form) {
      layui.form.render();
    }
  };

  const collectPluginPayload = (data) => {
    const payload = {
      enabled: normalizeEnabled(data[FIELD_ENABLED]),
      timeout: (data[FIELD_TIMEOUT] || "").trim(),
      script: data[FIELD_SCRIPT] || ""
    };

    delete data[FIELD_ENABLED];
    delete data[FIELD_TIMEOUT];
    delete data[FIELD_SCRIPT];
    return payload;
  };

  const originalPopup = component.popup.bind(component);
  component.popup = function patchedPopup(opt = {}) {
    if (opt.submit !== SAVE_URL) {
      return originalPopup(opt);
    }

    const originalDone = opt.done;
    const originalRenderComplete = opt.renderComplete;
    let savedCommodityId = Number(opt?.assign?.id || 0);
    const assignSnapshot = Object.assign({}, opt?.assign || {});

    opt.renderComplete = function renderComplete(unique, layIndex) {
      if (typeof originalRenderComplete === "function") {
        originalRenderComplete(unique, layIndex);
      }

      if (savedCommodityId < 1) {
        const draft = getDraft(assignSnapshot);
        if (draft) {
          applyConfig(unique, draft);
        }
        return;
      }

      util.post(CONFIG_GET_URL, { commodity_id: savedCommodityId }, (res) => {
        const config = res.data || {};
        const hasSavedConfig = normalizeEnabled(config.enabled) === 1 || !!(config.script || "").trim();
        if (hasSavedConfig) {
          applyConfig(unique, config);
          clearDraft(assignSnapshot);
          return;
        }

        const draft = getDraft(assignSnapshot);
        if (draft) {
          applyConfig(unique, draft);
          return;
        }

        applyConfig(unique, config);
      }, false);
    };

    opt.submit = function submit(data, index) {
      if (savedCommodityId > 0) {
        data.id = savedCommodityId;
      }

      const pluginPayload = collectPluginPayload(data);
      if (pluginPayload.enabled === 1) {
        data.delivery_way = 1;
      }

      util.post(SAVE_URL, data, (res) => {
        const commodityId = Number(res?.data?.id || savedCommodityId || data.id || 0);
        if (commodityId < 1) {
          saveDraft(data, pluginPayload);
          layer.close(index);
          message.alert("Commodity saved. Reopen this item once to bind the JS script draft.", "success");
          if (typeof originalDone === "function") {
            originalDone(res, data);
          }
          return;
        }

        savedCommodityId = commodityId;
        clearDraft(data);

        util.post(CONFIG_SAVE_URL, {
          commodity_id: commodityId,
          enabled: pluginPayload.enabled,
          timeout: pluginPayload.timeout,
          script: pluginPayload.script
        }, () => {
          layer.close(index);
          const successMessage = !res.msg || res.msg === "success"
            ? "JS delivery configuration saved."
            : res.msg;
          message.alert(successMessage, "success");

          if (typeof originalDone === "function") {
            originalDone(res, data);
          }
        }, (error) => {
          message.alert(error.msg || "Failed to save JS delivery configuration.", "error");
        });
      }, (error) => {
        message.alert(error.msg, "error");
      });
    };

    return originalPopup(opt);
  };
})();
