import { staffAdminText } from '@/content/admin';

export type StaffRole = keyof typeof staffAdminText.roles;

export function staffRoleLabel(role: StaffRole): string {
    return staffAdminText.roles[role];
}
