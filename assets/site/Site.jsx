import React, { useEffect, useState } from "react";
import { send } from "../api/http.js";
import { types } from "../lib/trips.js";
import Contacts from "./Contacts";
import DocLink from "./DocLink";
import Header from "./Header";
import { BoardingPlace, Faq, Steps } from "./Info";

const empty = {
  contacts: [],
  steps: [],
  blocks: {},
  announcements: [],
  faq: [],
};

/** Page of the passenger. booking(note) returns the booking form, header holds the handlers of the menu. */
export default function Site({
  s,
  hint,
  point,
  arrival,
  type,
  header,
  booking,
}) {
  const [content, setContent] = useState(empty),
    [now, setNow] = useState(Date.now()),
    { blocks } = content;
  useEffect(() => {
    // Booking works without the texts, so an error here is not shown.
    send("/api/v1/content").then(
      ({ response, x }) => response.ok && setContent({ ...empty, ...x }),
      () => {},
    );
    // An announcement disappears at its time without a reload.
    const timer = setInterval(() => setNow(Date.now()), 30000);
    return () => clearInterval(timer);
  }, []);
  return (
    <>
      <Header
        signedIn={!!s.email}
        preview={s.preview}
        contacts={content.contacts}
        {...header}
      />
      {content.announcements
        .filter((x) => !x.endsAt || Date.parse(x.endsAt) > now)
        .map((x) => (
          <div className="announcement" role="status" key={x.id}>
            {x.text}
          </div>
        ))}
      <section className="hero">
        <div>
          <h1>{blocks.hero?.title}</h1>
          <p>
            {s.preview
              ? "Тестовый режим · билеты не действуют"
              : blocks.hero?.text}
          </p>
        </div>
      </section>
      <main>
        {booking(blocks.booking_note?.text)}
        {hint && <div className="demo">{hint}</div>}
        {content.steps.length > 0 && blocks.steps && (
          <Steps title={blocks.steps.title} steps={content.steps} />
        )}
        {blocks.boarding && <h2>{blocks.boarding.title}</h2>}
        <BoardingPlace
          point={point}
          arrival={arrival}
          transport={types[type]}
          preview={s.preview}
        />
        {content.faq.length > 0 && <Faq list={content.faq} />}
        <footer>
          <Contacts list={content.contacts} place="footer" />
          {s.docs.map((doc, i) => (
            <div key={i}>
              <DocLink doc={doc} />
            </div>
          ))}
        </footer>
      </main>
    </>
  );
}
