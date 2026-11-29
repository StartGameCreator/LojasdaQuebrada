/** Estrelas somente leitura (nota 0–5). */
export default function Stars({ value, count }: { value: number; count?: number }) {
  const full = Math.round(value);
  return (
    <span className="stars" title={`${value.toFixed(1)} de 5`}>
      {'★'.repeat(full)}
      <span className="stars__off">{'★'.repeat(5 - full)}</span>
      {count !== undefined && <span className="muted small"> ({count})</span>}
    </span>
  );
}
