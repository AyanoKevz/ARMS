{{--
    Item 5 of the renewal checklist (AF-PCR-A2), Proof/s of Accomplishment or
    Participation in OSH, in full: opened from the item's "View list"
    (renewal_documents). The upload takes one PDF, so the documents are
    combined into it. Styled in practitioner-renewal.css.

    Included by the renewal page outside every .x_panel: a panel moves on
    hover (transform), which would put a modal inside it under its own
    backdrop, so it would close on the first click.

    Expects $modalId.
--}}
<div class="modal fade pr-proof-modal" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="{{ $modalId }}Label">5. Proof of Accomplishment or Participation in OSH</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning pr-proof-merge" role="note">
                    <strong>Merge them into one PDF file</strong> (maximum 15 MB). This item has only one
                    file upload, so all of the documents below go in that one file.
                </div>
                <p class="pr-proof-intro">One electronic / scanned copy of each that applies to you:</p>
                <ol class="pr-proof-list" type="a">
                    <li>Accident Reports</li>
                    <li>Safety Inspection Reports</li>
                    <li>Safety Audit Reports</li>
                    <li>
                        Latest DOLE reportorial requirements, marked received by DOLE:
                        <ol type="i">
                            <li>Report on Safety Organization (RSO)</li>
                            <li>Safety and Health Committee Minutes of the Meeting</li>
                            <li>Work Accident / Illness Report (WAIR)</li>
                            <li>Annual Exposure Data Report (AEDR)</li>
                            <li>Annual Medical Report (AMR)</li>
                        </ol>
                    </li>
                    <li>Work Environment Measurement (WEM) Result Report, if available</li>
                    <li>DOLE-approved Construction Safety and Health Program (for those applying in the Construction Industry)</li>
                    <li>OSH Program prepared / implemented, marked received by DOLE</li>
                    <li>Other documents the evaluator may require, if deemed necessary</li>
                </ol>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary btn-sm px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
