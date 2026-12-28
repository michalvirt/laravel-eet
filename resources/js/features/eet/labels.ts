export const resultLabels: Record<string, string> = {
    confirmed: 'Potvrzeno',
    verification_ok: 'Ověření v pořádku',
    unverified: 'Neověřený podpis',
    rejected: 'Zamítnuto',
    temporary_error: 'Dočasná chyba',
    timeout: 'Bez odpovědi',
    network: 'Chyba spojení',
    invalid_response: 'Neplatná odpověď',
    pending: 'Bez výsledku',
};

const sourceLabels: Record<string, string> = {
    issue: 'Vystavení dokladu',
    manual: 'Ruční odeslání',
    worker: 'Automatické opakování',
    scheduler: 'Plánovač',
    canary: 'Ověřovací volání',
    migrated: 'Převzatý záznam',
};

export const resultLabel = (result: string) => resultLabels[result] ?? 'Neznámý výsledek';
export const sourceLabel = (source: string) => sourceLabels[source] ?? source;
export const resultColor = (result: string) =>
    result === 'confirmed' || result === 'verification_ok'
        ? 'success'
        : result === 'rejected' || result === 'unverified'
          ? 'error'
          : 'warning';
