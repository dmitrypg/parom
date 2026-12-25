// The indexes match App\Domain\Network.
export const routes = ["Керчь — Тамань", "Тамань — Керчь"],
  types = ["Паром", "Электропоезд", "Катер"];
export const date = (n = 0) =>
  new Date(Date.now() + 10800000 + n * 86400000).toISOString().slice(0, 10);
// crypto.randomUUID is available only on HTTPS and localhost.
export const uid = () =>
  crypto.randomUUID?.() ??
  "10000000-1000-4000-8000-100000000000".replace(/[018]/g, (c) =>
    (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16),
  );
export const live = (t) => !["Отменён", "Заменён", "Неявка"].includes(t.status);
// State before the first response of the server.
export const initial = () => ({
  max: 8,
  docs: [
    ["Условия использования сайта", "/terms.pdf", 1],
    ["Политика обработки персональных данных", "/privacy.pdf", 1],
  ],
  points: Array.from({ length: 6 }, () => Array(9).fill("")),
  tickets: [],
  demo: false,
  delivery: true,
});
