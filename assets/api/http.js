const pause = (ms) => new Promise((done) => setTimeout(done, ms));

/**
 * Sends a request and reads the JSON answer. After a lost connection it repeats only the requests
 * that are safe to repeat: reading, and writing with an Idempotency-Key.
 */
export async function send(url, options = {}) {
  const { method = "GET", headers = {} } = options,
    repeatable = method === "GET" || "Idempotency-Key" in headers;
  let response;
  for (let left = repeatable ? 1 : 0; !response; left--)
    try {
      response = await fetch(url, options);
    } catch {
      if (left <= 0) throw Error("Нет связи с сервером. Проверьте интернет и попробуйте ещё раз.");
      await pause(1000);
    }
  if (response.status === 204) return { response, x: null };
  try {
    return { response, x: await response.json() };
  } catch {
    throw Error("Сервер временно не отвечает. Попробуйте ещё раз через минуту.");
  }
}
