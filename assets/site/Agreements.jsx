import React from "react";
import DocLink from "./DocLink";

export default function Agreements({ docs, terms, onTerms, policy, onPolicy }) {
  return (
    <div className="checks">
      <label>
        <input
          required
          type="checkbox"
          checked={terms}
          onChange={(e) => onTerms(e.target.checked)}
        />{" "}
        <span>
          Принимаю <DocLink doc={docs[0]} />
        </span>
      </label>
      <label>
        <input
          required
          type="checkbox"
          checked={policy}
          onChange={(e) => onPolicy(e.target.checked)}
        />
        <span>
          Соглашаюсь на обработку персональных данных ·{" "}
          <DocLink doc={docs[1]} />
        </span>
      </label>
    </div>
  );
}
