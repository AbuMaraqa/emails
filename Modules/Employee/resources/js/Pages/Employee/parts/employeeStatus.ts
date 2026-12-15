/** EmployeeStatus: 1 active, 0 inactive, 2 left the company. */
export const EMPLOYEE_ACTIVE = 1;
export const EMPLOYEE_INACTIVE = 0;
export const EMPLOYEE_LEFT = 2;

export function employeeStatusTone(status: number): 'success' | 'neutral' | 'warning' {
    return status === EMPLOYEE_ACTIVE ? 'success' : status === EMPLOYEE_LEFT ? 'warning' : 'neutral';
}
