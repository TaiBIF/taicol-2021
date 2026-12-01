<?php

namespace App\Http\Resources;

use App\ImportUsageLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsageLogCollection extends JsonResource
{
    private const ACTION_MAP = [
        ImportUsageLog::ACTION_FIRST_IMPORT => 'import',
        ImportUsageLog::ACTION_APPEND => 'append',
        ImportUsageLog::ACTION_OVERWRITE => 'overwrite',
        ImportUsageLog::ACTION_USAGE_ADD => 'add',
        ImportUsageLog::ACTION_USAGE_UPDATE => 'edit',
        ImportUsageLog::ACTION_USAGE_DELETE => 'delete',
    ];

    private const STATUS_MAP = [
        'accepted' => 'o',
        'not-accepted' => 'x',
        'misapplied' => '≠',
        'undetermined' => '?',
    ];

    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'created_at' => $this->created_at->format('Y-m-d'),
            'action' => self::ACTION_MAP[$this->action],
            'edited_name' => isset($this->taxonName) ? $this->taxonName->name : null,
            'name_status' => isset($this->status) ? self::STATUS_MAP[$this->status] : null,
            'item' => isset($this->columns) ? str_replace(',', ', ', $this->columns) : null,
            'by' => $this->user->name,
        ];
    }
}