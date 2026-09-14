export function participantSessionHeaders(
  headers: Record<string, string> = {}
): Record<string, string> {
  const token = localStorage.getItem('des_participant_session')?.trim();

  return token
    ? { ...headers, 'X-Participant-Session': token }
    : headers;
}
