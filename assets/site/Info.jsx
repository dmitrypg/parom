import React from "react";
import {
  CalendarDays,
  Clock3,
  MapPin,
  ParkingCircle,
  ScanLine,
  Ticket,
} from "lucide-react";

const stepIcons = {
  calendar: CalendarDays,
  ticket: Ticket,
  clock: Clock3,
  scan: ScanLine,
};

export function Steps({ title, steps }) {
  return (
    <>
      <h2>{title}</h2>
      <section className="steps">
        {steps.map((x) => {
          const Icon = stepIcons[x.icon];
          return (
            <article key={x.id}>
              {Icon && <Icon />}
              {x.text}
            </article>
          );
        })}
      </section>
    </>
  );
}

/** A point is a list: place, address, hint, parking, its address, its price, its hint, two pictures. */
export function BoardingPlace({ point, arrival, transport, preview }) {
  return (
    <section className="pair card info">
      <div>
        <MapPin />
        <h3>{point?.[0]}</h3>
        {point?.[1] && <b>{point[1]}</b>}
        {point?.[2] && <p>{point[2]}</p>}
        {arrival?.[0] && (
          <p>Прибытие: {arrival.slice(0, 2).filter(Boolean).join(", ")}</p>
        )}
        {point?.[7] ? (
          <img src={point[7]} alt="Место посадки" />
        ) : (
          <small>
            {preview && "Ориентиры условные · "}
            {transport}
          </small>
        )}
      </div>
      {point?.[3] && (
        <div>
          <ParkingCircle />
          <h3>{["Парковка", point[5]].filter(Boolean).join(" · ")}</h3>
          <b>{point[3]}</b>
          {point[4] && <p>{point[4]}</p>}
          {point[6] && <p>{point[6]}</p>}
          {point[8] ? (
            <img src={point[8]} alt="Парковка" />
          ) : (
            point[5] && (
              <div className="scheme">
                Ⓟ · · · · {point[5]} · · · · <MapPin /> {transport}
              </div>
            )
          )}
        </div>
      )}
    </section>
  );
}

export function Faq({ list }) {
  return (
    <>
      <h2>Вопросы и ответы</h2>
      <section className="card faq">
        {list.map((x) => (
          <details key={x.id}>
            <summary>{x.question}</summary>
            <p>{x.answer}</p>
          </details>
        ))}
      </section>
    </>
  );
}
