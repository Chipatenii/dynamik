// Employer self-registration (DYN-CR-002), as the server sends it.

export type ApplicantRole = 'hr' | 'payroll';
export type ApplicationStatus = 'draft' | 'submitted' | 'changes_requested' | 'approved' | 'rejected';
export type EmployerDocumentType =
    'certificate_of_incorporation' | 'tax_certificate' | 'bank_statement' | 'sample_payroll' | 'company_profile';
