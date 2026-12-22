<?php

namespace Database\Seeders;

use App\Models\DocumentField;
use App\Models\DocumentType;
use App\Services\PractitionerApplicationService;
use Illuminate\Database\Seeder;

class DocumentFieldSeeder extends Seeder
{
    public function run(): void
    {
        $fields = [

            // ── Type 1: Legal Requirements to Operate Business
            'LEGAL_REQ' => [
                ['name' => 'DOLE Registration',           'code' => 'LEGAL_01', 'input_type' => 'file'],
                ['name' => 'Business Registration Authority', 'code' => 'LEGAL_02_TYPE', 'input_type' => 'text'],
                ['name' => 'Business Registration',       'code' => 'LEGAL_02', 'input_type' => 'file'],
                ['name' => 'Articles of Incorporation',   'code' => 'LEGAL_03', 'input_type' => 'file'],
                ['name' => 'Mayor\'s Permit',             'code' => 'LEGAL_04', 'input_type' => 'file'],
                ['name' => 'BIR Registration & TIN',      'code' => 'LEGAL_05', 'input_type' => 'file'],
                ['name' => 'DOLE clearance',              'code' => 'LEGAL_06', 'input_type' => 'file'],
                ['name' => 'Lease/Ownership Agreement',   'code' => 'LEGAL_07', 'input_type' => 'file'],
            ],

            // ── Type 2: Training Management and Staff
            'TRAINING_MGMT' => [
                ['name' => 'Organizational Chart',        'code' => 'TRAIN_01', 'input_type' => 'file'],
                ['name' => 'TESDA Certificate',           'code' => 'TRAIN_02', 'input_type' => 'file'],
                ['name' => 'Training Monitoring',         'code' => 'TRAIN_03', 'input_type' => 'file'],
                ['name' => 'Training Management Plan',    'code' => 'TRAIN_04', 'input_type' => 'file'],
            ],

            // ── Type 3: Premises Including Occupational Safety
            'PREMISES_SAFETY' => [
                ['name' => 'Location Map',                'code' => 'PREM_01', 'input_type' => 'file'],
                ['name' => 'Site Floor Plan',             'code' => 'PREM_02', 'input_type' => 'file'],
                ['name' => 'OSH Policy & Program',        'code' => 'PREM_03', 'input_type' => 'file'],
                ['name' => 'Decontamination Procedures',  'code' => 'PREM_04', 'input_type' => 'file'],
                ['name' => 'Safety Officers List',        'code' => 'PREM_05', 'input_type' => 'file'],
                ['name' => 'BOSH SO1/SO2',                'code' => 'PREM_08', 'input_type' => 'file'],
                ['name' => 'First-Aiders List',           'code' => 'PREM_06', 'input_type' => 'file'],
                ['name' => 'First-Aider Certificate',      'code' => 'PREM_07', 'input_type' => 'file'],
                ['name' => 'Certificate Validity Date',   'code' => 'PREM_DATE', 'input_type' => 'date'],
            ],

            // ── Type 4: Policies on Intellectual Property and Data Protection
            'IP_DATA_POLICY' => [
                ['name' => 'Data Protection Officer',     'code' => 'IP_DPO_NAME', 'input_type' => 'text'],
                ['name' => 'Data Privacy Policy',         'code' => 'IP_01',       'input_type' => 'file'],
                ['name' => 'Intellectual Property Policy','code' => 'IP_02',       'input_type' => 'file'],
            ],

            // ── Type 5: Quality Assurance and Enhancement
            'QUALITY_ASSURANCE' => [
                ['name' => 'Course Review Procedures',    'code' => 'QA_01', 'input_type' => 'file'],
                ['name' => 'Test Results Summary',        'code' => 'QA_02', 'input_type' => 'file'],
                ['name' => 'Evaluation Summary',          'code' => 'QA_03', 'input_type' => 'file'],
                ['name' => 'Assessment Tools',             'code' => 'QA_04', 'input_type' => 'file'],
                ['name' => 'Participant Directory Template','code' => 'QA_05', 'input_type' => 'file'],
                ['name' => 'Attendance Sheet Template',   'code' => 'QA_06', 'input_type' => 'file'],
                ['name' => 'Emergency First Aid Manual',  'code' => 'QA_07', 'input_type' => 'file'],
                ['name' => 'Occupational First Aid Manual','code' => 'QA_08', 'input_type' => 'file'],
                ['name' => 'Standard First Aid Manual',   'code' => 'QA_09', 'input_type' => 'file'],
            ],

            // ── Type 6: Training Equipment and Materials
            'TRAINING_EQUIPMENT' => [
                ['name' => 'Equipment & Materials List',  'code' => 'EQUIP_01', 'input_type' => 'file'],
            ],

            // ── Practitioner Documentary Requirements
            // PRAC_00 is the AF-PCN-A1 form the system generates on submission;
            // it is evaluated alongside the uploads, and re-uploaded by the
            // applicant if rejected. PRAC_03 is the only optional upload — it
            // applies solely to applicants with a previous employer.
            'PRAC_DOCS' => [
                ['name' => 'Application Form (DOLE-BWC AF-PCN-A1)',         'code' => 'PRAC_00', 'input_type' => 'file'],
                ['name' => 'Original Certificate of Employment',            'code' => 'PRAC_01', 'input_type' => 'file'],
                ['name' => 'Actual Duties and Responsibilities',            'code' => 'PRAC_02', 'input_type' => 'file'],
                ['name' => 'Certificate of Employment (Previous Employer)', 'code' => 'PRAC_03', 'input_type' => 'file'],
                ['name' => 'Certificate of Completion — 40-hour Basic OSH', 'code' => 'PRAC_04', 'input_type' => 'file'],
                ['name' => 'Certificates of Attendance (OSH Trainings)',    'code' => 'PRAC_05', 'input_type' => 'file'],
                ['name' => 'College Diploma or Transcript of Records',      'code' => 'PRAC_06', 'input_type' => 'file'],
                ['name' => 'Proof of OSH-Related Accomplishments',          'code' => 'PRAC_07', 'input_type' => 'file'],
            ],

            // ── Consultant Documentary Requirements
            // Same idea: CONS_00 is the generated AF-PCN-A1 (item 1 of the
            // checklist). CONS_06, the PRC ID, is the only optional upload —
            // it applies only to licensed professionals.
            'CONS_DOCS' => [
                ['name' => 'Application Form (DOLE-BWC AF-PCN-A1)',                        'code' => 'CONS_00', 'input_type' => 'file'],
                ['name' => 'Certificate of Employment or Consultancy Contract',            'code' => 'CONS_01', 'input_type' => 'file'],
                ['name' => 'List of OSH Consultancy Projects with Client Validation',      'code' => 'CONS_02', 'input_type' => 'file'],
                ['name' => 'Certificate of Completion of Advanced OSH Courses',            'code' => 'CONS_03', 'input_type' => 'file'],
                ['name' => 'Proof of at least 5 Years OSH Experience in a Supervisory Capacity', 'code' => 'CONS_04', 'input_type' => 'file'],
                ['name' => 'Photocopy of College Diploma or Transcript of Records',        'code' => 'CONS_05', 'input_type' => 'file'],
                ['name' => 'Professional License (PRC ID)',                                'code' => 'CONS_06', 'input_type' => 'file'],
            ],

            // ── Practitioner / Consultant Renewal Requirements (AF-PCR-A2)
            // The same checklist for both types, under each type's own codes:
            // PRAC_R00 / CONS_R00 is the generated renewal form, the others
            // the uploads (items 2 – 7; item 1, the photo, is printed on the
            // form). Items 6 – 7 are asked only after a change of employer
            // or position.
            'PRAC_RENEWAL_DOCS' => $this->renewalFields('practitioner'),
            'CONS_RENEWAL_DOCS' => $this->renewalFields('consultant'),
        ];

        foreach ($fields as $typeCode => $typeFields) {
            $docType = DocumentType::where('code', $typeCode)->first();
            if (! $docType) {
                continue;
            }

            foreach ($typeFields as $field) {
                DocumentField::firstOrCreate(
                    ['code' => $field['code']],
                    [
                        'document_type_id' => $docType->id,
                        'name'             => $field['name'],
                        'input_type'       => $field['input_type'],
                    ]
                );
            }
        }
    }

    /** One type's renewal checklist, from PractitionerApplicationService::RENEWAL_DOCUMENTS. */
    private function renewalFields(string $type): array
    {
        $fields = [[
            'name'       => 'Renewal Application Form (DOLE-BWC AF-PCR-A2)',
            'code'       => PractitionerApplicationService::RENEWAL_FORM_CODES[$type],
            'input_type' => 'file',
        ]];

        foreach (PractitionerApplicationService::RENEWAL_DOCUMENTS as $code => [$title]) {
            $fields[] = [
                'name'       => $title,
                'code'       => PractitionerApplicationService::renewalDocumentCode($type, $code),
                'input_type' => 'file',
            ];
        }

        return $fields;
    }
}
