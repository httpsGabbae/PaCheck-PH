export interface LegalDocumentSection {
  title: string;
  summary: string;
  bullet_points: string[];
}

export const LEGAL_AND_SAFETY_DOCUMENTS: Record<'how_it_works' | 'terms' | 'privacy', LegalDocumentSection> = {
  how_it_works: {
    title: 'How PaCheck PH (PCPH) works safely',
    summary:
      'PaCheck PH connects commuters who want a fresh 3-second view of a public outdoor spot with nearby people already standing within 200 meters.',
    bullet_points: [
      'Choose an approved public outdoor spot on the map (station entrances, sidewalks, flood corners) and pick one of six structured check tags.',
      'Spend 1 Check Pass. If no nearby scout claims the spot within 15 minutes, your pass is returned automatically.',
      'A nearby scout records a live, muted 3-second clip directly from their camera (gallery uploads are disabled).',
      'Our server strips all audio, checks for safety, blurs bystander faces, and deletes the raw file immediately before you watch.',
      'Approve the clip to award the scout 15 points (redeemable for Globe/Smart/DITO prepaid load or merchant eGCs). Clips auto-delete after 24 hours.',
    ],
  },
  terms: {
    title: 'Terms of use & two-bucket reward rules',
    summary:
      'By creating an account on PaCheck PH (PCPH), you agree to strict outdoor-only filming rules and our separation between requester Check Passes and scout reward points.',
    bullet_points: [
      'Check Passes (Requester bucket): Closed-loop digital service vouchers usable solely inside PaCheck PH. Passes are non-refundable to cash, non-transferable, and can never be withdrawn.',
      'Scout Reward Points (Contributor bucket): Cannot be purchased with cash. Points are earned strictly by completing verified 3-second checks and redeemed for prepaid mobile load or third-party merchant e-gift certificates.',
      'Independent contributors: Scouts choose when and whether to claim a spot. There are no shifts, quotas, uniforms, or employment relationship.',
      'Outdoor public spots only: Never enter private premises, film inside malls/banks/schools/homes, or argue with security guards. Use "Guard asked me to stop" anytime for a zero-penalty cancel.',
      'Safety hours & weather pauses: Requests close automatically during curfew hours (default 10:00 PM to 5:00 AM PHT) and during active typhoon warnings.',
    ],
  },
  privacy: {
    title: 'Data privacy & anti-wiretapping notice (RA 10173 & RA 4200)',
    summary:
      'PaCheck PH is engineered for data minimization so everyday visual checks protect bystanders and scouts.',
    bullet_points: [
      'Zero audio recording (RA 4200): Microphone access is never requested, and our server strips all audio streams from every uploaded video.',
      'Automated face blurring & portrait blocking (RA 10173): Server-side computer vision blurs detected faces on every frame and rejects close-up shots of individual people.',
      'Automated explicit-content blocking: Uploaded clips are screened for explicit content before storage; violations trigger immediate deletion and account suspension.',
      '24-hour hard deletion: Raw uploads are deleted seconds after processing, and blurred clips are permanently deleted 24 hours after capture.',
      'Scout location privacy: Requesters only see how many scouts are within 300 meters of a public spot—never an individual scout’s exact GPS coordinates or mobile number.',
    ],
  },
};
