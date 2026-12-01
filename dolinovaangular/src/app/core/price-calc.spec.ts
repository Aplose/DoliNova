import { describe, expect, it } from 'vitest';
import { calculPriceTotal, sumDocumentTotals } from './price-calc';

describe('calculPriceTotal (OFF-24 parity vs Dolibarr HT path)', () => {
  it('computes a simple HT line with 20% VAT', () => {
    const r = calculPriceTotal({ qty: 2, subprice: 100, tvaTx: 20 });
    expect(r.total_ht).toBe(200);
    expect(r.total_tva).toBe(40);
    expect(r.total_ttc).toBe(240);
  });

  it('applies line discount before VAT', () => {
    const r = calculPriceTotal({ qty: 1, subprice: 100, tvaTx: 20, remisePercent: 10 });
    expect(r.total_ht).toBe(90);
    expect(r.total_tva).toBe(18);
    expect(r.total_ttc).toBe(108);
  });

  it('handles zero VAT', () => {
    const r = calculPriceTotal({ qty: 3, subprice: 33.33, tvaTx: 0 });
    expect(r.total_ht).toBe(99.99);
    expect(r.total_tva).toBe(0);
    expect(r.total_ttc).toBe(99.99);
  });

  it('adds local tax type 1 on HT (e.g. 2%)', () => {
    const r = calculPriceTotal({
      qty: 1,
      subprice: 100,
      tvaTx: 20,
      localtax: { use1: true, type1: '1', rate1: 2 },
    });
    expect(r.total_ht).toBe(100);
    expect(r.total_tva).toBe(20);
    expect(r.total_localtax1).toBe(2);
    expect(r.total_ttc).toBe(122);
  });

  it('sums document totals with global remise', () => {
    const a = calculPriceTotal({ qty: 1, subprice: 100, tvaTx: 20 });
    const b = calculPriceTotal({ qty: 1, subprice: 50, tvaTx: 10 });
    const tot = sumDocumentTotals([a, b], 10);
    expect(tot.estimated).toBe(true);
    expect(tot.total_ht).toBe(135); // (100+50)*0.9
    expect(tot.total_ttc).toBe(roundish(tot.total_ht + tot.total_tva));
  });
});

function roundish(n: number): number {
  return Math.round(n * 100) / 100;
}
