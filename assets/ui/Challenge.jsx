import React from "react";
import SmartCaptcha from "../Captcha";

/** Yandex SmartCaptcha when the server sends its key, otherwise four digits on a picture. */
export default function Challenge({ captcha, onAnswer, onRefresh, onError }) {
  if (captcha?.key)
    return (
      <SmartCaptcha
        key={captcha.id}
        sitekey={captcha.key}
        onToken={onAnswer}
        onError={onError}
      />
    );
  return (
    <div className="challenge">
      {captcha ? (
        <>
          <img src={captcha.src} alt="Четыре цифры" />
          <input
            required
            aria-label="Код с картинки"
            placeholder="Код с картинки"
            inputMode="numeric"
            pattern="[0-9]{4}"
            maxLength={4}
            autoComplete="off"
            value={captcha.answer}
            onChange={(e) => onAnswer(e.target.value)}
          />
        </>
      ) : (
        <span>Проверочный код</span>
      )}
      <button type="button" onClick={onRefresh} title="Новый код">
        ↻
      </button>
    </div>
  );
}
