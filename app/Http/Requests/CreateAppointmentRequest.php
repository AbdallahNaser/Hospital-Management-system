<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        if (auth()->check() && auth()->user()->hasRole('patient') && auth()->user()->patient) {
            $this->merge([
                'patient_id' => auth()->user()->patient->id,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = Appointment::$rules;
        $rules['service_id'] = [
            'required',
            'integer',
            Rule::in(Service::CORE_SERVICE_IDS),
            Rule::exists('services', 'id')->where('status', Service::ACTIVE),
        ];

        return $rules;
    }

    /**
     * @return array|string[]
     */
    public function messages()
    {
        return [
            'service_id.required' => 'Service field is required.',
            'service_id.in' => 'Selected service is not supported. Allowed service IDs are 1, 2, 3, and 4.',
            'service_id.exists' => 'Selected service is inactive or does not exist.',
            'patient_id.required' => 'Patient field is required.',
            'from_time.required' => 'Please select appointment time slot.',
        ];
    }
}
