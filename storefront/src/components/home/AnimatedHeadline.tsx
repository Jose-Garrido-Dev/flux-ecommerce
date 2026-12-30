/** Divide el titular en palabras para animarlas una a una (solo transform, sin ocultar el texto). */
export function AnimatedHeadline({ text }: { text: string }) {
  const words = text.split(/\s+/);
  return (
    <>
      {words.map((w, i) => (
        <span key={i}>
          <span className="word-mask">
            <span className="word" style={{ animationDelay: `${80 + i * 70}ms` }}>
              {w}
            </span>
          </span>
          {i < words.length - 1 && " "}
        </span>
      ))}
    </>
  );
}
