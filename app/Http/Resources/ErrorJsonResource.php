<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

class ErrorJsonResource extends JsonResource
{
    public $statusCode;

    /**
     * Create a new resource instance.
     *
     * @param mixed $resource
     * @param int $statusCode
     */
    public function __construct($resource, $statusCode = 400)
    {
        parent::__construct($resource);
        $this->statusCode = $statusCode;
    }


    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'message'=>$this->resource,
            'status' => $this->statusCode,
            'errors' => [
                'message' => [$this->resource],
            ],
        ];
    }

    /**
     * Create an HTTP response that represents the object.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $statusCode
     * @return \Illuminate\Http\Response
     */
    public function toResponse($request, $statusCode = null)
    {
        return response()->json($this->toArray($request), $statusCode ?? $this->statusCode);
    }
}
