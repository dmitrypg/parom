import React, { useEffect, useRef } from "react";

const SCRIPT = "https://smartcaptcha.cloud.yandex.ru/captcha.js?render=onload";
let loading;
const load = () =>
  (loading ??= new Promise((done, fail) => {
    const el = document.createElement("script");
    el.src = SCRIPT;
    el.onload = done;
    el.onerror = fail;
    document.head.append(el);
  }));

// Widget of Yandex SmartCaptcha. The token goes to the server instead of the digits.
export default function SmartCaptcha({ sitekey, onToken, onError }) {
  const box = useRef();
  useEffect(() => {
    let id,
      stopped = false;
    load().then(
      () => {
        const start = () => {
          if (stopped) return;
          if (!window.smartCaptcha) return setTimeout(start, 100);
          id = window.smartCaptcha.render(box.current, {
            sitekey,
            hl: "ru",
            callback: onToken,
          });
        };
        start();
      },
      () => onError("Проверка от ботов не загрузилась. Обновите страницу."),
    );
    return () => {
      stopped = true;
      if (id !== undefined) window.smartCaptcha?.destroy(id);
    };
  }, [sitekey]);
  return <div ref={box} style={{ minHeight: 100, width: "100%" }} />;
}
