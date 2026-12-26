import React, { useEffect, useRef, useState } from "react";

/** Reads a QR code with the camera and passes its text to read(). */
export default function Camera({ read }) {
  const ref = useRef(),
    [msg, M] = useState("Разрешите доступ к камере");
  useEffect(() => {
    let stream,
      done = false,
      timer;
    (async () => {
      try {
        let decode = (await import("jsqr")).default;
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: "environment" } },
        });
        if (done) {
          stream.getTracks().forEach((x) => x.stop());
          return;
        }
        let el = ref.current;
        el.srcObject = stream;
        await el.play();
        M("Наведите камеру на QR-код");
        let c = document.createElement("canvas"),
          ctx = c.getContext("2d", { willReadFrequently: true });
        timer = setInterval(() => {
          if (done || !el.videoWidth) return;
          c.width = el.videoWidth;
          c.height = el.videoHeight;
          ctx.drawImage(el, 0, 0);
          let q = decode(
            ctx.getImageData(0, 0, c.width, c.height).data,
            c.width,
            c.height,
          );
          if (q) {
            clearInterval(timer);
            read(q.data);
          }
        }, 240);
      } catch {
        M("Камера недоступна. Введите код вручную.");
      }
    })();
    return () => {
      done = true;
      clearInterval(timer);
      stream?.getTracks().forEach((x) => x.stop());
    };
  }, []);
  return (
    <>
      <video muted playsInline ref={ref} />
      <p>{msg}</p>
    </>
  );
}
