export interface LegalDocumentSection {
  title: string;
  summary: string;
  bullet_points: string[];
}

export const LEGAL_AND_SAFETY_DOCUMENTS: Record<'how_it_works' | 'terms' | 'privacy', LegalDocumentSection> = {
  how_it_works: {
    title: 'Safety guide',
    summary:
      'PaCheck PH is in pilot testing. It connects people who want a quick 3-second look at a public street with another user who is already nearby.',
    bullet_points: [
      'Pick a public outdoor spot on the map (such as a road, sidewalk, or station entrance) and select what you want checked: queue, flood, open status, crowd, traffic, or weather.',
      'Each request uses 1 Check Pass. If nobody nearby claims it within 15 minutes, the pass returns automatically.',
      'A nearby Scout within about 200 to 300 meters films a live, silent 3-second clip directly from their phone camera. Gallery uploads are blocked.',
      'Before the clip is shown, audio is removed, detected faces are blurred, and the raw upload is deleted right away.',
      'Approve the clip once you have watched it, or flag it if it looks wrong or unsafe. Every clip is deleted automatically after 24 hours.',
    ],
  },
  terms: {
    title: 'Pilot terms',
    summary:
      'By creating an account during the PaCheck PH pilot, you agree to keep all filming strictly outdoors in public areas and to follow these pilot rules.',
    bullet_points: [
      'Pilot Check Passes: Passes are used only inside PaCheck PH to request street clips. They have no cash value, cannot be transferred, and cannot be withdrawn.',
      'Pilot Scout Points: Points are earned inside the app when your 3-second clips are approved. They cannot be bought or withdrawn as cash.',
      'Voluntary participation: Scouts decide if and when to accept a nearby request. There are no schedules, quotas, uniforms, or employment terms.',
      'Public outdoor areas only: Never enter private property or film inside homes, subdivisions, malls, banks, hospitals, schools, or restricted sites. If a security guard asks you to stop, tap "Guard asked me to stop" to cancel with no penalty.',
      'Curfew and bad weather pauses: Requests pause automatically during late-night curfew hours (10:00 PM to 5:00 AM PHT by default) and during typhoon or severe weather pauses.',
    ],
  },
  privacy: {
    title: 'Privacy notice (RA 10173 & RA 4200)',
    summary:
      'PaCheck PH limits what gets recorded and stored so quick street checks respect bystanders and contributors.',
    bullet_points: [
      'No sound recording (RA 4200): The app never asks for microphone access, and any audio track is removed before a clip is saved.',
      'Face blurring and close-up blocking (RA 10173): Detected faces are blurred before the clip is shown, and close-up shots of individual people are rejected. Because automated blurring can miss faces at awkward angles or in poor lighting, Scouts must film wide outdoor scenes and never target individuals.',
      'Safety screening: Uploaded clips are screened for explicit content before storage. Violations result in immediate removal and account suspension.',
      '24-hour automatic deletion: Raw uploads are removed right after processing, and blurred clips are deleted 24 hours after capture.',
      'Location privacy: Requesters only see how many Scouts are nearby (within roughly 300 meters), never a Scout’s exact GPS position or mobile number.',
    ],
  },
};
