/** Audit actions in plain words, for staff reading the log. */
const labels: Record<string, string> = {
    'loan.issued': 'Lent an item',
    'loan.renewed': 'Renewed a loan',
    'loan.returned': 'Took back an item',
    'hold.placed': 'Placed a hold',
    'hold.cancelled': 'Cancelled a hold',
    'hold.ready': 'Set a copy aside for a hold',
    'hold.expired': 'A hold expired',
    'fine.payment': 'Recorded a payment',
    'fine.waiver': 'Waived a fine',
    'title.created': 'Added a title',
    'title.updated': 'Edited a title',
    'copy.added': 'Added a copy',
    'copy.status_changed': 'Changed a copy status',
    'copy.moved': 'Moved a copy to another title',
    'account.created': 'Created an account',
    'account.member_registered': 'Registered a member',
    'account.staff_created': 'Created a staff account',
    'account.role_changed': 'Changed a staff role',
    'account.suspended': 'Suspended an account',
    'account.reactivated': 'Reactivated an account',
    'account.password_reset': 'Set a new password',
    'rules.updated': 'Changed lending rules',
    'closure.added': 'Added a closed day',
    'closure.removed': 'Removed a closed day',
    'auth.signed_in': 'Signed in',
    'auth.signed_out': 'Signed out',
    'auth.failed': 'Failed sign-in',
    'auth.locked_out': 'Sign-in locked for a while',
    'maintenance.run': 'Daily upkeep ran',
};

export function auditLabel(action: string): string {
    return labels[action] ?? action.replace(/[._]/g, ' ');
}

const areas: Record<string, string> = {
    loan: 'Loans',
    hold: 'Holds',
    fine: 'Fines',
    title: 'Titles',
    copy: 'Copies',
    account: 'Accounts',
    rules: 'Lending rules',
    closure: 'Closed days',
    auth: 'Sign-ins',
    maintenance: 'Upkeep',
};

export function areaLabel(area: string): string {
    return areas[area] ?? area;
}
