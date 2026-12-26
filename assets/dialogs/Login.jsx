import React, { useState } from "react";
import Submit from "../ui/Submit";

/** Asks for the email and sends a code to it. mail, agreements and captcha are shared with the booking form. */
export default function Login({
  preview,
  hint,
  mail,
  agreements,
  captcha,
  accepted,
  answered,
  busy,
  clearNotice,
  onSubmit,
}) {
  const [registration, setRegistration] = useState(false);
  return (
    <form
      onSubmit={async (e) => {
        e.preventDefault();
        // The server refuses a new email without the agreements, so the form shows them.
        if (!(await onSubmit()) && !accepted) setRegistration(true);
      }}
    >
      <h2>
        {registration
          ? "Регистрация"
          : preview
            ? "Вход с тестовой почтой"
            : "Вход по почте"}
      </h2>
      {hint}
      {mail}
      {registration && agreements}
      {captcha}
      <Submit busy={busy} busyText="Подождите…" disabled={!answered}>
        Получить код
      </Submit>
      <button
        type="button"
        onClick={() => {
          setRegistration(!registration);
          clearNotice();
        }}
      >
        {registration ? "Уже есть аккаунт" : "Зарегистрироваться"}
      </button>
    </form>
  );
}
