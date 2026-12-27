// A short signal for the employee who looks at the passenger and not at the screen.
export default function signal(ok) {
  navigator.vibrate?.(ok ? 120 : [120, 80, 120]);
  try {
    const audio = new AudioContext(),
      tone = audio.createOscillator();
    tone.frequency.value = ok ? 880 : 220;
    tone.connect(audio.destination);
    tone.start();
    tone.stop(audio.currentTime + (ok ? 0.15 : 0.4));
    tone.onended = () => audio.close();
  } catch {}
}
