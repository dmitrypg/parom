// Dates come as "2026-12-26", moments as anything that Date accepts. The time zone is Moscow.
const day = (d, options) => new Date(d + "T12:00").toLocaleDateString("ru", options);
const moment = (t, options) =>
  new Date(t).toLocaleString("ru", { timeZone: "Europe/Moscow", ...options });

/** 26 декабря 2026 г. */
export const longDate = (d) => day(d, { day: "numeric", month: "long", year: "numeric" });
/** 26.12.2026 */
export const shortDate = (d) => d.split("-").reverse().join(".");
export const weekday = (d) => day(d, { weekday: "long" });
/** 26 декабря в 09:00 */
export const longTime = (t) =>
  moment(t, { day: "numeric", month: "long", hour: "2-digit", minute: "2-digit" });
/** 26.12.2026, 09:00 */
export const shortTime = (t) => moment(t, { dateStyle: "short", timeStyle: "short" });
export const count = (n, one, few, many) =>
  n +
  " " +
  (n % 100 >= 11 && n % 100 <= 14
    ? many
    : n % 10 === 1
      ? one
      : [2, 3, 4].includes(n % 10)
        ? few
        : many);
export const seats = (n) => count(n, "место", "места", "мест");
