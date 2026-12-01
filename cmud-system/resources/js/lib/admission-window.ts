type AdmissionWindow = {
    admission_opens_on: string | null;
    admission_closes_on: string | null;
};

/** Admission bounds are calendar dates, even when Laravel serializes them as ISO timestamps. */
export function isWithinAdmissionWindow(batch: AdmissionWindow, date: string): boolean {
    const day = date.slice(0, 10);
    const opensOn = batch.admission_opens_on?.slice(0, 10);
    const closesOn = batch.admission_closes_on?.slice(0, 10);

    return (!opensOn || day >= opensOn) && (!closesOn || day <= closesOn);
}

export function admissionWindowMessage(batch: AdmissionWindow, date: string): string | null {
    if (isWithinAdmissionWindow(batch, date)) return null;
    const opensOn = batch.admission_opens_on?.slice(0, 10);
    const closesOn = batch.admission_closes_on?.slice(0, 10);

    return opensOn && date.slice(0, 10) < opensOn
        ? `Enrollment opens on ${opensOn}.`
        : `Admission closed on ${closesOn}. Select a batch with an open admission period.`;
}
