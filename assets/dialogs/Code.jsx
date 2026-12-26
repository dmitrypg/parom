import React from "react";
import Field from "../ui/Field";
import Submit from "../ui/Submit";

/** Code from the letter. demoCode is filled only on a test site. */
export default function Code({
  email,
  demoCode,
  booking,
  busy,
  onSubmit,
  onAgain,
}) {
  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        onSubmit(Object.fromEntries(new FormData(e.currentTarget)));
      }}
    >
      <h2>Подтверждение почты</h2>
      <p>
        {email} ·{" "}
        {demoCode ? (
          <>
            Демо-код <b>{demoCode}</b>
          </>
        ) : (
          "Код из письма"
        )}{" "}
        действует 5 минут.
      </p>
      <Field title="Одноразовый код" name="code" required />
      <Submit busy={busy} busyText="Подождите…">
        {booking ? "Подтвердить и забронировать" : "Подтвердить"}
      </Submit>
      <button type="button" onClick={onAgain}>
        Запросить заново
      </button>
    </form>
  );
}
