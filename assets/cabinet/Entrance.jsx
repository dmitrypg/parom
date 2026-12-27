import React from "react";
import { ScanLine, Settings, Waves } from "lucide-react";
import Submit from "../ui/Submit";

function PasswordForm({ email, captcha, answered, busy, onLogin }) {
  return (
    <form
      className="passwordForm"
      onSubmit={(e) => {
        e.preventDefault();
        const values = new FormData(e.currentTarget);
        onLogin({
          email: values.get("username"),
          password: values.get("password"),
        });
      }}
    >
      <label>
        Электронная почта
        <input
          type="email"
          name="username"
          required
          autoComplete="username"
          defaultValue={email}
          placeholder="name@example.ru"
        />
      </label>
      <label>
        Пароль
        <input
          name="password"
          type="password"
          autoComplete="current-password"
          maxLength={128}
          required
          placeholder="Введите пароль"
        />
      </label>
      {captcha}
      <Submit busy={busy} busyText="Подождите…" disabled={!answered}>
        Войти
      </Submit>
    </form>
  );
}

/** First page of the staff cabinet and of the administrator panel. The rest goes to the login form. */
export default function Entrance({
  staff,
  ready,
  role,
  notice,
  onOpen,
  onLogout,
  ...login
}) {
  return (
    <section className="portal">
      <div className="portalCard">
        <div className="brand">
          <span>
            <Waves />
          </span>{" "}
          Пролив
        </div>
        {staff ? <ScanLine /> : <Settings />}
        <h1>{staff ? "Рабочее место сотрудника" : "Панель администратора"}</h1>
        <p>
          {staff
            ? "Оформление билетов, резервы и контроль посадки"
            : "Рейсы, транспорт, лимиты и управление сайтом"}
        </p>
        {!ready ? (
          <p>Проверяем сеанс…</p>
        ) : role ? (
          <>
            <button className="primary" onClick={onOpen}>
              Продолжить работу
            </button>
            {!staff && <a href="/admin/easyadmin">EasyAdmin</a>}
            <button className="block" onClick={onLogout}>
              Выйти
            </button>
          </>
        ) : (
          <>
            <small>Вход для персонала</small>
            <PasswordForm {...login} />
          </>
        )}
        {notice && <p role="alert">{notice}</p>}
      </div>
    </section>
  );
}
