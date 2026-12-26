import React from "react";

/** Contacts for one place of the page: "header" or "footer". */
export default function Contacts({ list, place }) {
  return list
    .filter((x) => x.places.includes(place))
    .map((x) => (
      <div key={x.id}>
        {x.title && <small>{x.title}</small>}
        <b>{x.url ? <a href={x.url}>{x.value}</a> : x.value}</b>
        {x.hours && <p>{x.hours}</p>}
      </div>
    ));
}
