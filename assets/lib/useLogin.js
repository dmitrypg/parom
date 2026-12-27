import { useEffect, useRef, useState } from "react";

/**
 * Login by a code from a letter, and by a password for the staff. needed tells that a form with the
 * captcha is on the screen. The server accepts an answer once, so each attempt gets a new captcha.
 */
export function useLogin({ service, s, trip, api, call, needed, onError }) {
  const [email, setEmail] = useState(""),
    [terms, setTerms] = useState(false),
    [policy, setPolicy] = useState(false),
    [captcha, setCaptcha] = useState(null),
    // The server sends the code here only on a test site.
    [demoCode, setDemoCode] = useState(""),
    serial = useRef(0);

  async function refreshCaptcha() {
    const i = ++serial.current;
    try {
      const x = await api("challenge", {
        ...trip,
        purpose: service ? "password" : "code",
      });
      if (i === serial.current) setCaptcha({ ...x.challenge, answer: "" });
    } catch (e) {
      onError(e.message);
    }
  }
  useEffect(() => {
    if (needed && !captcha) refreshCaptcha();
  }, [needed, !!captcha]);
  // A test site gives the address itself.
  useEffect(() => {
    if (!service && s.testEmail) setEmail(s.testEmail);
  }, [s.testEmail]);

  async function attempt(action, fields) {
    const x = await call(action, {
      ...fields,
      captcha: captcha && { id: captcha.id, answer: captcha.answer },
    });
    setCaptcha(null);
    return x;
  }
  /** Sends a code to the email. Returns false when the server refuses. */
  async function requestCode() {
    const x = await attempt("code", {
      email,
      terms,
      policy,
      version: s.docs
        .slice(0, 2)
        .map((doc) => doc[2])
        .join(),
    });
    if (x) setDemoCode(x.code);
    return !!x;
  }
  /** Returns "code" when the server also asks for a code, "done" after the login. */
  async function enterPassword(values) {
    const x = await attempt("password", values);
    if (!x) return "";
    if (x.next !== "code") return "done";
    setEmail(values.email);
    setDemoCode(x.code);
    return "code";
  }
  const verify = ({ code }) => call("verify", { email, code });
  function reset() {
    setTerms(false);
    setPolicy(false);
    setCaptcha(null);
  }

  return {
    email,
    setEmail,
    demoCode,
    answered: !!captcha?.answer,
    requestCode,
    enterPassword,
    verify,
    reset,
    // Props of <Agreements> and <Challenge>.
    agreements: { terms, policy, onTerms: setTerms, onPolicy: setPolicy },
    challenge: {
      captcha,
      onAnswer: (answer) => setCaptcha((x) => ({ ...x, answer })),
      onRefresh: refreshCaptcha,
      onError,
    },
  };
}
