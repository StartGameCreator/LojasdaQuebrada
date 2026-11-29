import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, dateTime, downloadFile, errorMessage } from '../lib/api';
import type { Invoice } from '../types';

interface Props {
  orderId: number;
  /** true no painel do lojista: permite anexar, emitir pelo ERP e remover. */
  canManage?: boolean;
}

/** Nota fiscal do pedido: o comprador baixa; o lojista anexa a nota ou pede a emissão ao ERP. */
export default function InvoiceCard({ orderId, canManage = false }: Props) {
  const qc = useQueryClient();
  const [form, setForm] = useState({ number: '', series: '', access_key: '' });
  const [pdf, setPdf] = useState<File | null>(null);
  const [xml, setXml] = useState<File | null>(null);

  const key = ['invoice', orderId];
  const { data: invoice, isLoading } = useQuery({
    queryKey: key,
    // Enquanto o ERP emite, consulta de 5 em 5 segundos.
    refetchInterval: (q) => ((q.state.data as Invoice | null | undefined)?.status === 'processing' ? 5000 : false),
    queryFn: async () => (await api.get<Invoice | null>(`/orders/${orderId}/invoice`)).data,
  });

  const refresh = () => qc.invalidateQueries({ queryKey: key });

  const attach = useMutation({
    mutationFn: () => {
      const body = new FormData();
      Object.entries(form).forEach(([k, v]) => v && body.append(k, v));
      if (pdf) body.append('pdf', pdf);
      if (xml) body.append('xml', xml);
      return api.post(`/seller/orders/${orderId}/invoice`, body);
    },
    onSuccess: () => {
      setForm({ number: '', series: '', access_key: '' });
      setPdf(null);
      setXml(null);
      refresh();
    },
  });
  const issue = useMutation({ mutationFn: () => api.post(`/seller/orders/${orderId}/invoice/issue`), onSuccess: refresh });
  const remove = useMutation({ mutationFn: () => api.delete(`/seller/orders/${orderId}/invoice`), onSuccess: refresh });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    attach.mutate();
  };

  if (isLoading) return <p className="muted small">Carregando…</p>;

  const mutationError = attach.error ?? issue.error ?? remove.error;

  return (
    <div className="chat">
      {invoice?.status === 'processing' && <p className="small">⏳ O ERP está emitindo a nota fiscal…</p>}
      {invoice?.status === 'error' && <p className="error small">Falha na emissão: {invoice.error}</p>}

      {invoice?.status === 'issued' && (
        <p className="small">
          <strong>NF {invoice.number}</strong>
          {invoice.series && ` · série ${invoice.series}`}
          {invoice.issued_at && ` · ${dateTime(invoice.issued_at)}`}
          {invoice.access_key && (
            <>
              <br />
              <span className="muted">Chave: {invoice.access_key}</span>
            </>
          )}
        </p>
      )}

      {invoice?.status === 'issued' && (
        <div className="actions">
          {invoice.has_pdf && (
            <button className="link" onClick={() => downloadFile(`/orders/${orderId}/invoice/pdf`, `nota-fiscal-${orderId}.pdf`)}>
              Baixar PDF
            </button>
          )}
          {invoice.has_xml && (
            <button className="link" onClick={() => downloadFile(`/orders/${orderId}/invoice/xml`, `nota-fiscal-${orderId}.xml`)}>
              Baixar XML
            </button>
          )}
          {!invoice.has_pdf && !invoice.has_xml && <span className="muted small">Sem arquivo anexado.</span>}
          {canManage && (
            <button className="link danger" onClick={() => confirm('Remover a nota fiscal deste pedido?') && remove.mutate()}>
              Remover
            </button>
          )}
        </div>
      )}

      {!invoice && !canManage && <p className="muted small">O vendedor ainda não anexou a nota fiscal deste pedido.</p>}

      {canManage && invoice?.status !== 'processing' && (
        <>
          <form className="form" onSubmit={onSubmit}>
            <strong className="small">{invoice ? 'Substituir nota fiscal' : 'Anexar nota fiscal já emitida'}</strong>
            <div className="two-cols">
              <input placeholder="Número" value={form.number} onChange={(e) => setForm({ ...form, number: e.target.value })} maxLength={20} required />
              <input placeholder="Série" value={form.series} onChange={(e) => setForm({ ...form, series: e.target.value })} maxLength={5} />
            </div>
            <input placeholder="Chave de acesso (44 dígitos)" value={form.access_key} onChange={(e) => setForm({ ...form, access_key: e.target.value.replace(/\D/g, '') })} maxLength={44} />
            <label>
              PDF (DANFE)
              <input type="file" accept="application/pdf" onChange={(e) => setPdf(e.target.files?.[0] ?? null)} />
            </label>
            <label>
              XML
              <input type="file" accept=".xml,text/xml,application/xml" onChange={(e) => setXml(e.target.files?.[0] ?? null)} />
            </label>
            <button type="submit" disabled={attach.isPending}>
              Salvar nota
            </button>
          </form>
          <button className="link" onClick={() => issue.mutate()} disabled={issue.isPending}>
            Emitir pelo meu ERP
          </button>
        </>
      )}

      {mutationError && <p className="error small">{errorMessage(mutationError)}</p>}
    </div>
  );
}
