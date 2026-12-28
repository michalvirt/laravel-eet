export const roleLabels: Record<string, string> = { admin: 'Administrátor', user: 'Uživatel' };

export const roleLabel = (role: string) => roleLabels[role] ?? role;
