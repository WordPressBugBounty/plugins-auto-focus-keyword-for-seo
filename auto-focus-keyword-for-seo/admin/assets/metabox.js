jQuery(document).ready(function () {
  // Unchecked, this box means "remove" only when it was checked before: the field beside it says so.
  const initial = "input[name='afkw_disable_initial']";
  let changes = 0, waiting = 0;
  jQuery(document).on("change", "#afkw-disable-afk", function () {
    changes++;
    jQuery(initial).val("1");
  });

  // The block editor stores the box without printing it again. Once a request has stored it, its state is the one to
  // start from: the next save must not remove what somebody else has checked meanwhile.
  if (window.wp && wp.apiFetch && wp.apiFetch.use) {
    wp.apiFetch.use(function (options, next) {
      const form = options.body;
      if (!(form instanceof FormData) || !form.has("afkw_disable_initial")) return next(options);
      const sent = changes, alone = !waiting++;
      return next(options).then(function (response) {
        waiting--;
        // The address says that the box was stored. The next save says it again all the same when it was changed since the
        // request, or when another request had no answer yet: the server may store that one last. One that fails never has any.
        if (alone && sent === changes && response && /[?&]afkw_setting_stored=/.test(response.url)) {
          jQuery(initial).val(form.has("disable_afk") ? "1" : "0");
        }
        return response;
      });
    });
  }

  // Localized editor values are absent on onboarding and other admin screens.
  if (typeof php_vars !== "object" || php_vars === null) return;
  const data = {
    disable_afk: php_vars.disable_afk === "1",
    disable_auto_sync: php_vars.disable_auto_sync === "1",
    blacklist: php_vars.blacklist === "1",
  };

  if (!data.disable_afk && !data.disable_auto_sync && !data.blacklist) {
    jQuery(
      "<div style='background-color: #00bf72; color: #fff; font-weight: bold; padding: 10px 10px 1px; margin-bottom: 5px;'>Note: If Focus keyword field is empty then Post title will be added as Focus keyword. You can add your own custom focus keyword and it will work fine or disable auto focus keyword from sidebar or globally from <a href='admin.php?page=auto-focus-keyword-for-seo' target='_blank' style='color: #fff!important'>Settings page</a></p>"
    ).insertBefore("#wpseo-metabox-root label:first-child");
  }
});
