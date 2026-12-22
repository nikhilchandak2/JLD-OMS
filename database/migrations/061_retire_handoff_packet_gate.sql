-- Handover packets are no longer part of the daily order and dispatch process.
-- Existing packet rows stay in place. Stage 6 no longer waits for a packet.

UPDATE crm_stage_exit_criteria
SET is_mandatory = 0,
    is_active = 0,
    help_text = 'Retired. Orders and dispatch no longer use handover packets.'
WHERE field_key = 'handoff_packet_transferred';
