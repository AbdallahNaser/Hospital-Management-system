<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateFrontAppointmentRequest extends FormRequest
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

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = Appointment::$rules;
        unset($rules['patient_id']);
        $rules['service_id'] = [
            'required',
            'integer',
            Rule::in(Service::CORE_SERVICE_IDS),
            Rule::exists('services', 'id')->where('status', Service::ACTIVE),
        ];
        $rules['email'] = 'required|email|max:255|regex:/^([a-z0-9\+_\-]+)(\.[a-z0-9\+_\-]+)*@([a-z0-9\-]+\.)+[a-z]{2,6}$/ix';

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
            'from_time.required' => 'Please select appointment time slot.',
        ];
    }
}
