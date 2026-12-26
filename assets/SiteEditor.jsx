import React, { useState } from "react";
import Field from "./ui/Field";
import Panel from "./ui/Panel";
import Submit from "./ui/Submit";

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

// A time is stored in UTC and edited in the time zone of the computer.
const Input = ({ kind, value, set, ...rest }) =>
  kind === "time" ? (
    <Field kind="datetime-local" value={toLocal(value)} onChange={(x) => set(toIso(x))} {...rest} />
  ) : (
    <Field kind={kind} value={value} onChange={set} {...rest} />
  );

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
    <Panel title={config.title}>
      {config.hint && <p>{config.hint}</p>}
      {rows.map((row, i) => (
        <div className="record" key={row.id ?? "new" + i}>
          <div className="fields">
            {config.fields.map(([k, title, kind]) => (
              <Input key={k} title={title} kind={kind} value={row[k]} set={(x) => change(i, k, x)} />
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
        <Submit
          className="cta"
          busy={busy}
          onClick={async () => {
            const y = await save({ section: config.section, rows });
            if (y) setRows(y.desk.site[config.section]);
          }}
        >
          Сохранить
        </Submit>
      </div>
    </Panel>
  );
}

function Texts({ title, hint, fields, saved, save, busy }) {
  const [x, set] = useState(saved);
  return (
    <Panel title={title}>
      {hint && <p>{hint}</p>}
      <div className="fields">
        {fields.map(([k, l, kind]) => (
          <Input key={k} title={l} kind={kind} value={x[k]} set={(y) => set({ ...x, [k]: y })} />
        ))}
      </div>
      <Submit className="cta" busy={busy} onClick={() => save(x)}>
        Сохранить
      </Submit>
    </Panel>
  );
}

function Blocks({ saved, save, busy }) {
  const [rows, setRows] = useState(saved),
    change = (i, k, x) =>
      setRows(rows.map((row, j) => (i === j ? { ...row, [k]: x } : row)));
  return (
    <Panel title="Заголовки и пояснения">
      {rows.map((row, i) => (
        <div className="record" key={row.place}>
          <b>{places[row.place]}</b>
          <div className="fields">
            {row.place !== "booking_note" && (
              <Input title="Заголовок" value={row.title} set={(x) => change(i, "title", x)} />
            )}
            {["hero", "booking_note"].includes(row.place) && (
              <Input title="Текст" value={row.text} set={(x) => change(i, "text", x)} />
            )}
          </div>
          <Input title="Показывать" kind="check" value={row.enabled} set={(x) => change(i, "enabled", x)} />
        </div>
      ))}
      <Submit className="cta" busy={busy} onClick={() => save({ section: "blocks", rows })}>
        Сохранить
      </Submit>
    </Panel>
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
