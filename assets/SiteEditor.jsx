import React, { useState } from "react";

const places = {
    hero: "Главная: заголовок и подзаголовок",
    booking_note: "Пояснение под формой бронирования",
    steps: "Раздел «Как организована поездка»",
    boarding: "Раздел «Как добраться до точки посадки»",
  },
  lists = [
    {
      section: "contacts",
      title: "Контакты",
      blank: { type: "phone", title: "", value: "", hours: "", header: true, footer: true, enabled: true },
      fields: [
        ["type", "Вид", [["phone", "Телефон"], ["email", "Почта"], ["telegram", "Telegram"], ["max", "MAX"], ["address", "Адрес"]]],
        ["title", "Название"],
        ["value", "Номер, адрес или ссылка"],
        ["hours", "Часы работы"],
        ["header", "В шапке", "check"],
        ["footer", "В подвале", "check"],
      ],
    },
    {
      section: "steps",
      title: "Шаги поездки",
      blank: { text: "", icon: "calendar", enabled: true },
      fields: [
        ["text", "Текст"],
        ["icon", "Иконка", [["calendar", "Календарь"], ["ticket", "Билет"], ["clock", "Часы"], ["scan", "QR-код"]]],
      ],
    },
    {
      section: "announcements",
      title: "Объявления",
      hint: "Полоса вверху сайта. После окончания срока скрывается сама. Время вашего компьютера.",
      blank: { text: "", startsAt: null, endsAt: null, enabled: true },
      fields: [
        ["text", "Текст"],
        ["startsAt", "Показывать с", "time"],
        ["endsAt", "Показывать до", "time"],
      ],
    },
    {
      section: "faq",
      title: "Вопросы и ответы",
      hint: "Пока список пустой, раздела на сайте нет.",
      blank: { question: "", answer: "", enabled: true },
      fields: [
        ["question", "Вопрос"],
        ["answer", "Ответ", "area"],
      ],
    },
  ];
const toLocal = (iso) => {
  if (!iso) return "";
  const at = new Date(iso);
  return new Date(at - at.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
};
// The server expects a time zone and no milliseconds.
const toIso = (local) =>
  local ? new Date(local).toISOString().slice(0, 19) + "+00:00" : null;

function Field({ name, title, kind, value, set }) {
  if (kind === "check")
    return (
      <label>
        <input type="checkbox" checked={!!value} onChange={(e) => set(e.target.checked)} />
        {title}
      </label>
    );
  return (
    <label>
      {title}
      {Array.isArray(kind) ? (
        <select value={value} onChange={(e) => set(e.target.value)}>
          {kind.map(([k, l]) => (
            <option key={k} value={k}>
              {l}
            </option>
          ))}
        </select>
      ) : kind === "time" ? (
        <input type="datetime-local" value={toLocal(value)} onChange={(e) => set(toIso(e.target.value))} />
      ) : kind === "area" ? (
        <textarea rows={3} value={value ?? ""} onChange={(e) => set(e.target.value)} />
      ) : (
        <input value={value ?? ""} onChange={(e) => set(e.target.value)} />
      )}
    </label>
  );
}

function ListEditor({ config, saved, save, busy }) {
  const [rows, setRows] = useState(saved),
    change = (i, k, x) =>
      setRows(rows.map((row, j) => (i === j ? { ...row, [k]: x } : row))),
    up = (i) => {
      const next = [...rows];
      [next[i - 1], next[i]] = [next[i], next[i - 1]];
      setRows(next);
    };
  return (
    <section className="panel">
      <h3>{config.title}</h3>
      {config.hint && <p>{config.hint}</p>}
      {rows.map((row, i) => (
        <div className="record" key={row.id ?? "new" + i}>
          <div className="fields">
            {config.fields.map(([k, title, kind]) => (
              <Field key={k} name={k} title={title} kind={kind} value={row[k]} set={(x) => change(i, k, x)} />
            ))}
          </div>
          <div className="bar">
            <label>
              <input type="checkbox" checked={row.enabled} onChange={(e) => change(i, "enabled", e.target.checked)} />
              Показывать
            </label>
            {i > 0 && config.section !== "announcements" && (
              <button type="button" onClick={() => up(i)}>
                Выше
              </button>
            )}
            <button type="button" onClick={() => setRows(rows.filter((_, j) => j !== i))}>
              Удалить
            </button>
          </div>
        </div>
      ))}
      <div className="bar">
        <button type="button" onClick={() => setRows([...rows, config.blank])}>
          Добавить
        </button>
        <button
          className="cta"
          disabled={busy}
          onClick={async () => {
            const y = await save({ section: config.section, rows });
            if (y) setRows(y.desk.site[config.section]);
          }}
        >
          Сохранить
        </button>
      </div>
    </section>
  );
}

function Texts({ title, hint, fields, saved, save, busy }) {
  const [x, set] = useState(saved);
  return (
    <section className="panel">
      <h3>{title}</h3>
      {hint && <p>{hint}</p>}
      <div className="fields">
        {fields.map(([k, l, kind]) => (
          <Field key={k} name={k} title={l} kind={kind} value={x[k]} set={(y) => set({ ...x, [k]: y })} />
        ))}
      </div>
      <button className="cta" disabled={busy} onClick={() => save(x)}>
        Сохранить
      </button>
    </section>
  );
}

function Blocks({ saved, save, busy }) {
  const [rows, setRows] = useState(saved),
    change = (i, k, x) =>
      setRows(rows.map((row, j) => (i === j ? { ...row, [k]: x } : row)));
  return (
    <section className="panel">
      <h3>Заголовки и пояснения</h3>
      {rows.map((row, i) => (
        <div className="record" key={row.place}>
          <b>{places[row.place]}</b>
          <div className="fields">
            {row.place !== "booking_note" && (
              <Field title="Заголовок" value={row.title} set={(x) => change(i, "title", x)} />
            )}
            {["hero", "booking_note"].includes(row.place) && (
              <Field title="Текст" value={row.text} set={(x) => change(i, "text", x)} />
            )}
          </div>
          <Field title="Показывать" kind="check" value={row.enabled} set={(x) => change(i, "enabled", x)} />
        </div>
      ))}
      <button className="cta" disabled={busy} onClick={() => save({ section: "blocks", rows })}>
        Сохранить
      </button>
    </section>
  );
}

export default function SiteEditor({ site, run, busy }) {
  const save = (x) => run("site", x, "Тексты сайта сохранены"),
    common = { save, busy };
  return (
    <>
      {lists.map((config) => (
        <ListEditor key={config.section} config={config} saved={site[config.section]} {...common} />
      ))}
      <Blocks saved={site.blocks} {...common} />
      <Texts
        title="Название и описание сайта"
        fields={[
          ["title", "Название вкладки браузера"],
          ["description", "Описание для поисковиков"],
        ]}
        saved={site.meta}
        save={(x) => save({ section: "meta", ...x })}
        busy={busy}
      />
      <Texts
        title="Письма"
        hint="Рейс, места и QR-код система подставляет сама. Контакты подвала добавляются после подписи."
        fields={[
          ["intro", "Вступление", "area"],
          ["signature", "Подпись", "area"],
        ]}
        saved={site.mail}
        save={(x) => save({ section: "mail", ...x })}
        busy={busy}
      />
    </>
  );
}
