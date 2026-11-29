import type { Variant } from '../types';

export interface VariantRow {
  id?: number;
  values: Record<string, string>;
  sku: string;
  price: string;
  stock: string;
  active: boolean;
}

export interface VariantsState {
  /** Nomes das opções (ex.: Cor, Tamanho). Máximo de 3. */
  names: string[];
  rows: VariantRow[];
}

export const emptyVariants: VariantsState = { names: [], rows: [] };

export function fromVariants(list: Variant[]): VariantsState {
  const names: string[] = [];
  for (const v of list) for (const k of Object.keys(v.options)) if (!names.includes(k)) names.push(k);

  return {
    names,
    rows: list.map((v) => ({
      id: v.id,
      values: { ...v.options },
      sku: v.sku ?? '',
      price: v.price ?? '',
      stock: String(v.stock),
      active: v.active,
    })),
  };
}

/** Converte o estado da tela no corpo aceito por PUT /seller/products/{id}/variants. */
export function toPayload(state: VariantsState) {
  return state.rows.map((r) => ({
    id: r.id ?? null,
    options: Object.fromEntries(
      state.names.map((n) => [n, (r.values[n] ?? '').trim()] as const).filter(([, v]) => v !== ''),
    ),
    sku: r.sku.trim() || null,
    price: r.price === '' ? null : Number(r.price),
    stock: Number(r.stock || 0),
    active: r.active,
  }));
}

/** Retorna uma mensagem se alguma linha estiver incompleta. */
export function validateVariants(state: VariantsState): string | null {
  if (state.rows.length > 0 && state.names.filter((n) => n.trim()).length === 0) {
    return 'Dê um nome às opções (ex.: Cor).';
  }
  const bad = state.rows.findIndex((r) => state.names.every((n) => !(r.values[n] ?? '').trim()));
  return bad >= 0 ? `Variação ${bad + 1}: preencha ao menos uma opção.` : null;
}

interface Props {
  value: VariantsState;
  onChange: (next: VariantsState) => void;
}

/** Editor de variações: define as opções (colunas) e uma linha por combinação, com estoque próprio. */
export default function VariantsEditor({ value, onChange }: Props) {
  const { names, rows } = value;

  const rename = (index: number, next: string) => {
    const old = names[index];
    const newNames = names.map((n, i) => (i === index ? next : n));
    // Mantém os valores já digitados ao renomear a coluna.
    const newRows = rows.map((r) => {
      const values = { ...r.values };
      if (old !== next) {
        values[next] = values[old] ?? '';
        delete values[old];
      }
      return { ...r, values };
    });
    onChange({ names: newNames, rows: newRows });
  };

  const removeName = (index: number) => {
    const old = names[index];
    onChange({
      names: names.filter((_, i) => i !== index),
      rows: rows.map((r) => {
        const values = { ...r.values };
        delete values[old];
        return { ...r, values };
      }),
    });
  };

  const patchRow = (index: number, patch: Partial<VariantRow>) =>
    onChange({ names, rows: rows.map((r, i) => (i === index ? { ...r, ...patch } : r)) });

  const addRow = () =>
    onChange({ names, rows: [...rows, { values: {}, sku: '', price: '', stock: '0', active: true }] });

  return (
    <div className="box">
      <strong>Variações</strong>{' '}
      <span className="muted small">(cor, tamanho… cada combinação tem estoque próprio e, se quiser, preço próprio)</span>

      <div className="actions" style={{ flexWrap: 'wrap' }}>
        {names.map((n, i) => (
          <span key={i} className="actions">
            <input value={n} placeholder="Nome da opção (ex.: Cor)" onChange={(e) => rename(i, e.target.value)} maxLength={40} />
            <button type="button" className="link danger" onClick={() => removeName(i)}>
              ×
            </button>
          </span>
        ))}
        {names.length < 3 && (
          <button type="button" className="link" onClick={() => onChange({ names: [...names, ''], rows })}>
            + Adicionar opção
          </button>
        )}
      </div>

      {names.length > 0 && (
        <>
          <table className="table">
            <thead>
              <tr>
                {names.map((n, i) => (
                  <th key={i}>{n || 'Opção'}</th>
                ))}
                <th>SKU</th>
                <th>Preço próprio</th>
                <th>Estoque</th>
                <th>Ativa</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {rows.map((r, ri) => (
                <tr key={ri}>
                  {names.map((n, i) => (
                    <td key={i}>
                      <input
                        className="quick"
                        value={r.values[n] ?? ''}
                        onChange={(e) => patchRow(ri, { values: { ...r.values, [n]: e.target.value } })}
                        maxLength={40}
                      />
                    </td>
                  ))}
                  <td>
                    <input className="quick" value={r.sku} onChange={(e) => patchRow(ri, { sku: e.target.value })} maxLength={60} />
                  </td>
                  <td>
                    <input className="quick" type="number" step="0.01" min="0.01" placeholder="do anúncio" value={r.price} onChange={(e) => patchRow(ri, { price: e.target.value })} />
                  </td>
                  <td>
                    <input className="quick" type="number" min="0" value={r.stock} onChange={(e) => patchRow(ri, { stock: e.target.value })} />
                  </td>
                  <td>
                    <input type="checkbox" checked={r.active} onChange={(e) => patchRow(ri, { active: e.target.checked })} />
                  </td>
                  <td>
                    <button type="button" className="link danger" onClick={() => onChange({ names, rows: rows.filter((_, i) => i !== ri) })}>
                      Remover
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <button type="button" className="link" onClick={addRow}>
            + Adicionar variação
          </button>
        </>
      )}
    </div>
  );
}
