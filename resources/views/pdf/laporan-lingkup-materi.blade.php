@extends('pdf.layouts.master')

@section('orientation', 'landscape')
@section('title', 'Laporan Lingkup Materi' . (isset($class) && $class ? ' - ' . $class->name : ''))
@section('doc-title', 'REKAPITULASI LINGKUP MATERI')

@section('meta-data')
<tr>
    <td style="width: 15%;"><strong>Kelas</strong></td>
    <td style="width: 35%;">: {{ $class->name ?? (optional(optional($scopes->first())->schoolClass)->name ?? 'Semua Kelas') }}</td>
    <td style="width: 15%;"><strong>Mata Pelajaran</strong></td>
    <td style="width: 35%;">: {{ $subject->name ?? (optional(optional($scopes->first())->subject)->name ?? 'Semua Mapel') }}</td>
</tr>
<tr>
    <td><strong>Guru / Wali Kelas</strong></td>
    <td>: {{ $teacher->name ?? '-' }}</td>
    <td><strong>Tanggal Cetak</strong></td>
    <td>: {{ $tanggal ?? date('d/m/Y H:i') }}</td>
</tr>
@endsection

@section('content')
<table class="table-data">
    <thead>
        <tr>
            <th style="width: 5%;">No</th>
            <th style="width: 14%;">Kode</th>
            <th style="width: 22%;">Mata Pelajaran</th>
            <th style="width: 15%;">Kelas / Fase</th>
            <th style="width: 29%;">Lingkup Materi / Topik</th>
            <th style="width: 15%;">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @forelse($scopes as $index => $scope)
        @php
            $code = $scope->code ?? $scope->scope_code ?? ('LM-' . str_pad($loop->iteration, 2, '0', STR_PAD_LEFT));
            $subjectName = optional($scope->subject)->name
                ?? optional($scope->subject)->title
                ?? ($scope->subject_name ?? ($subject->name ?? '-'));
            $className = optional($scope->schoolClass)->name
                ?? optional($scope->class)->name
                ?? ($scope->class_name ?? ($class->name ?? ($scope->phase ?? '-')));
            $title = $scope->title
                ?? $scope->name
                ?? $scope->scope_name
                ?? $scope->topic
                ?? $scope->description
                ?? '-';
            $notes = $scope->description
                ?? $scope->notes
                ?? $scope->semester
                ?? '-';
        @endphp
        <tr>
            <td class="text-center">{{ $loop->iteration }}</td>
            <td class="text-center">{{ $code }}</td>
            <td>{{ $subjectName }}</td>
            <td class="text-center">{{ $className }}</td>
            <td>{{ $title }}</td>
            <td>{{ $notes === $title ? '-' : $notes }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="text-center">Tidak ada data lingkup materi.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr style="background-color: #f9fafb; font-weight: bold;">
            <td colspan="4" class="text-center">TOTAL LINGKUP MATERI</td>
            <td colspan="2" class="text-center">{{ count($scopes ?? []) }} Lingkup Materi</td>
        </tr>
    </tfoot>
</table>
@endsection