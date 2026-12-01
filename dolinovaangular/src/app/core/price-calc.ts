/**
 * Local document line totals (OFF-24), aligned with Dolibarr `calcul_price_total` for the
 * common HT path (price_base_type = HT, progress = 100, no NPR bit).
 *
 * Local taxes: types 1/3/5 (on HT) and 2/4/6 (on HT+VAT), product/service gated like core.
 */

export type PriceBaseType = 'HT' | 'TTC';

export interface LocalTaxSpec {
  /** Dolibarr localtax1_type / localtax2_type as string digit */
  type1?: string | number;
  rate1?: number;
  type2?: string | number;
  rate2?: number;
  use1?: boolean;
  use2?: boolean;
}

export interface LinePriceInput {
  qty: number;
  subprice: number;
  tvaTx: number;
  remisePercent?: number;
  /** 0 = product, 1 = service */
  productType?: number;
  priceBaseType?: PriceBaseType;
  /** Multicurrency rate (default 1). */
  multicurrencyTx?: number;
  localtax?: LocalTaxSpec;
  /** info_bits & 1 = NPR (VAT not charged on TTC side). */
  infoBits?: number;
}

export interface LinePriceResult {
  total_ht: number;
  total_tva: number;
  total_localtax1: number;
  total_localtax2: number;
  total_ttc: number;
  /** Unit HT after line discount (MU). */
  pu_ht: number;
  estimated: true;
}

function roundMu(n: number): number {
  return Math.round((n + Number.EPSILON) * 1e6) / 1e6;
}

function roundMt(n: number): number {
  return Math.round((n + Number.EPSILON) * 100) / 100;
}

function appliesLocalTax(type: string | number | undefined, productType: number): boolean {
  const t = String(type ?? '0');
  if (t === '1' || t === '2') {
    return true;
  }
  if (t === '3' || t === '4') {
    return productType === 0;
  }
  if (t === '5' || t === '6') {
    return productType === 1;
  }
  return false;
}

/** Compute one line total the way Dolibarr does for HT unit prices. */
export function calculPriceTotal(input: LinePriceInput): LinePriceResult {
  const qty = Number(input.qty) || 0;
  const pu = Number(input.subprice) || 0;
  const remise = Number(input.remisePercent) || 0;
  const txtva = Number(input.tvaTx) || 0;
  const productType = Number(input.productType) || 0;
  const priceBaseType: PriceBaseType = input.priceBaseType === 'TTC' ? 'TTC' : 'HT';
  const infoBits = Number(input.infoBits) || 0;
  const lt = input.localtax ?? {};
  const use1 = !!lt.use1;
  const use2 = !!lt.use2;
  const rate1 = Number(lt.rate1) || 0;
  const rate2 = Number(lt.rate2) || 0;
  const type1 = lt.type1 ?? '0';
  const type2 = lt.type2 ?? '0';

  const totSansRemise = pu * qty;
  const totAvecRemise = totSansRemise * (1 - remise / 100);

  let totSansRemiseWithVat: number;
  let totAvecRemiseWithVat: number;
  let totSansRemiseWithoutVat: number;
  let totAvecRemiseWithoutVat: number;
  let puWithoutTax: number;
  let puWithMainVat: number;

  if (priceBaseType !== 'TTC') {
    totSansRemiseWithoutVat = totSansRemise;
    totAvecRemiseWithoutVat = totAvecRemise;
    totSansRemiseWithVat = roundMu(totSansRemise * (1 + txtva / 100));
    totAvecRemiseWithVat = roundMu(totAvecRemise * (1 + txtva / 100));
    puWithoutTax = pu;
    puWithMainVat = roundMu(pu * (1 + txtva / 100));
  } else {
    totSansRemiseWithVat = totSansRemise;
    totAvecRemiseWithVat = totAvecRemise;
    totSansRemiseWithoutVat = roundMu(totSansRemise / (1 + txtva / 100));
    totAvecRemiseWithoutVat = roundMu(totAvecRemise / (1 + txtva / 100));
    puWithoutTax = roundMu(pu / (1 + txtva / 100));
    puWithMainVat = pu;
  }

  let local1Sans = 0;
  let local1Avec = 0;
  let local2Sans = 0;
  let local2Avec = 0;

  // Local taxes included in VAT base (types 2/4/6)
  if (use1 && appliesLocalTax(type1, productType) && ['2', '4', '6'].includes(String(type1))) {
    local1Sans = roundMt(totSansRemiseWithVat * (rate1 / 100));
    local1Avec = roundMt(totAvecRemiseWithVat * (rate1 / 100));
  }
  if (use2 && appliesLocalTax(type2, productType) && ['2', '4', '6'].includes(String(type2))) {
    local2Sans = roundMt(totSansRemiseWithVat * (rate2 / 100));
    local2Avec = roundMt(totAvecRemiseWithVat * (rate2 / 100));
  }

  const vatFactor = infoBits & 1 ? 0 : txtva;
  let totalHt: number;
  let totalTtc: number;
  let totalTva: number;
  let puHt: number;

  if (priceBaseType !== 'TTC') {
    totalHt = roundMt(totAvecRemise);
    const ttcBis = roundMt(totAvecRemise * (1 + txtva / 100) + local1Avec + local2Avec);
    totalTtc = roundMt(totAvecRemise * (1 + vatFactor / 100) + local1Avec + local2Avec);
    totalTva = roundMt(ttcBis - (totalHt + local1Avec + local2Avec));
    puHt = roundMu(pu);
  } else {
    totalTtc = roundMt(totAvecRemise + local1Avec + local2Avec);
    const htBis = roundMt(totAvecRemise / (1 + txtva / 100));
    totalHt = roundMt(totAvecRemise / (1 + vatFactor / 100));
    totalTva = roundMt(totalTtc - (htBis + local1Avec + local2Avec));
    puHt = roundMu(puWithoutTax);
  }

  // Local taxes on HT (types 1/3/5) — added after main VAT
  if (use1 && appliesLocalTax(type1, productType) && ['1', '3', '5'].includes(String(type1))) {
    const add = roundMt(totAvecRemiseWithoutVat * (rate1 / 100));
    local1Avec = add;
    totalTtc = roundMt(totalTtc + add);
  }
  if (use2 && appliesLocalTax(type2, productType) && ['1', '3', '5'].includes(String(type2))) {
    const add = roundMt(totAvecRemiseWithoutVat * (rate2 / 100));
    local2Avec = add;
    totalTtc = roundMt(totalTtc + add);
  }

  void puWithMainVat;
  void local1Sans;
  void local2Sans;

  return {
    total_ht: totalHt,
    total_tva: totalTva,
    total_localtax1: local1Avec,
    total_localtax2: local2Avec,
    total_ttc: totalTtc,
    pu_ht: puHt,
    estimated: true,
  };
}

export interface DocTotals {
  total_ht: number;
  total_tva: number;
  total_localtax1: number;
  total_localtax2: number;
  total_ttc: number;
  estimated: true;
}

/** Sum line results; optional global discount percent applied on HT then VAT recomputed proportionally. */
export function sumDocumentTotals(
  lines: LinePriceResult[],
  globalRemisePercent = 0,
): DocTotals {
  let ht = 0;
  let tva = 0;
  let lt1 = 0;
  let lt2 = 0;
  let ttc = 0;
  for (const l of lines) {
    ht += l.total_ht;
    tva += l.total_tva;
    lt1 += l.total_localtax1;
    lt2 += l.total_localtax2;
    ttc += l.total_ttc;
  }
  if (globalRemisePercent) {
    const factor = 1 - globalRemisePercent / 100;
    ht = roundMt(ht * factor);
    tva = roundMt(tva * factor);
    lt1 = roundMt(lt1 * factor);
    lt2 = roundMt(lt2 * factor);
    ttc = roundMt(ht + tva + lt1 + lt2);
  } else {
    ht = roundMt(ht);
    tva = roundMt(tva);
    lt1 = roundMt(lt1);
    lt2 = roundMt(lt2);
    ttc = roundMt(ttc);
  }
  return { total_ht: ht, total_tva: tva, total_localtax1: lt1, total_localtax2: lt2, total_ttc: ttc, estimated: true };
}
