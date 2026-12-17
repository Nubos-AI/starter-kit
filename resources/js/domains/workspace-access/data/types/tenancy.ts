export interface DomainProofRecord {
  recordName: string;
  recordValue: string;
}

export interface TenantSite {
  key: string;
  label: string;
  defaultUrl: string;
  domain: string | null;
  isVerified: boolean;
  domainProof: DomainProofRecord | null;
  editUrl: string | null;
  canUpdateDomain: boolean;
  canVerifyDomain: boolean;
}
